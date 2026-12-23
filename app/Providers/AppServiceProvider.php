<?php

namespace App\Providers;

use App\Models\AssistantConversation;
use App\Models\Category;
use App\Models\Delivery;
use App\Models\Enquiry;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Message;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductionEntry;
use App\Models\PurchaseOrder;
use App\Models\QcInspection;
use App\Models\Quotation;
use App\Models\Supplier;
use App\Models\User;
use App\Observers\InvoiceObserver;
use App\Observers\OrderObserver;
use App\Policies\AssistantConversationPolicy;
use App\Policies\CategoryPolicy;
use App\Policies\DeliveryPolicy;
use App\Policies\EnquiryPolicy;
use App\Policies\ExpensePolicy;
use App\Policies\InvoicePolicy;
use App\Policies\MessagePolicy;
use App\Policies\OrderPolicy;
use App\Policies\ProductionEntryPolicy;
use App\Policies\ProductPolicy;
use App\Policies\PurchaseOrderPolicy;
use App\Policies\QcInspectionPolicy;
use App\Policies\QuotationPolicy;
use App\Policies\SupplierPolicy;
use App\Policies\UserPolicy;
use App\Support\Money;
use App\Support\PendingOtp;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Paginator::useBootstrapFive();

        if ($this->app->isProduction() && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // Lazy loading (N+1) is logged outside production so it shows up in development
        // and tests, but it never breaks a live request.
        Model::preventLazyLoading(! $this->app->isProduction());
        Model::handleLazyLoadingViolationUsing(function (Model $model, string $relation): void {
            Log::warning('Lazy loading detected', ['model' => $model::class, 'relation' => $relation]);
        });

        // Customer passwords. Privileged accounts add a 12-character minimum in their own form requests.
        Password::defaults(fn () => Password::min(8)->letters()->numbers());

        Order::observe(OrderObserver::class);
        Invoice::observe(InvoiceObserver::class);

        $this->registerPolicies();
        $this->registerGates();
        $this->registerRateLimiters();
        $this->registerViewHelpers();
    }

    /**
     * @money($value) prints an escaped BDT amount, for example "৳3,500.00".
     * The layouts also receive small unread counters. They are computed lazily
     * (a closure) so pages that never print them run no query.
     */
    private function registerViewHelpers(): void
    {
        Blade::directive('money', fn (string $expression) => "<?php echo e(\\App\\Support\\Money::format({$expression})); ?>");

        View::composer('layouts.app', function ($view) {
            $user = auth()->user();

            $view->with('unreadNotifications', $user && $user->isCustomer()
                ? $user->unreadNotifications()->count() : 0);
            $view->with('unreadMessages', $user && $user->isCustomer()
                ? Message::query()->forCustomer($user)->unreadByCustomer()->count() : 0);
        });

        View::composer('layouts.admin', function ($view) {
            $user = auth()->user();

            // Loaded once here so the sidebar permission checks do not lazy-load per link.
            $user?->loadMissing('permissions');

            $view->with('adminUnreadMessages', $user && $user->hasPermission('messages')
                ? Message::query()->unreadByAdmin()->count() : 0);
        });
    }

    private function registerPolicies(): void
    {
        Gate::policy(Order::class, OrderPolicy::class);
        Gate::policy(Invoice::class, InvoicePolicy::class);
        Gate::policy(Delivery::class, DeliveryPolicy::class);
        Gate::policy(ProductionEntry::class, ProductionEntryPolicy::class);
        Gate::policy(Message::class, MessagePolicy::class);
        Gate::policy(AssistantConversation::class, AssistantConversationPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Product::class, ProductPolicy::class);
        Gate::policy(Category::class, CategoryPolicy::class);
        Gate::policy(Supplier::class, SupplierPolicy::class);
        Gate::policy(PurchaseOrder::class, PurchaseOrderPolicy::class);
        Gate::policy(QcInspection::class, QcInspectionPolicy::class);
        Gate::policy(Expense::class, ExpensePolicy::class);
        Gate::policy(Enquiry::class, EnquiryPolicy::class);
        Gate::policy(Quotation::class, QuotationPolicy::class);
        Gate::policy(\App\Models\ExportLc::class, \App\Policies\ExportLcPolicy::class);
        Gate::policy(\App\Models\ExportShipment::class, \App\Policies\ExportShipmentPolicy::class);
    }

    /**
     * Module-level abilities that are not tied to a single model. There is deliberately no
     * Gate::before() bypass: every ability is decided by User::hasPermission() or a policy.
     */
    private function registerGates(): void
    {
        Gate::define('view-reports', fn (User $user) => $user->hasPermission('reports'));
        Gate::define('view-merchandising', fn (User $user) => $user->hasPermission('merchandising'));
        Gate::define('view-commercial', fn (User $user) => $user->hasPermission('commercial'));
        Gate::define('view-accounts', fn (User $user) => $user->hasPermission('accounts'));
        Gate::define('view-audit-log', fn (User $user) => $user->hasPermission('audit_logs'));
        Gate::define('manage-settings', fn (User $user) => $user->hasPermission('settings'));
        Gate::define('view-follow-ups', fn (User $user) => $user->hasPermission('orders') || $user->hasPermission('invoices'));

        // The assistant is available to any active signed-in customer or staff member while it is enabled (not to supplier logins).
        Gate::define('use-assistant', fn (User $user) => $user->is_active && ! $user->isSupplier() && (bool) config('assistant.enabled'));
    }

    /**
     * Named limiters, referenced by routes as throttle:<name>.
     * Keys combine the actor with the IP so one noisy client cannot lock out another.
     */
    private function registerRateLimiters(): void
    {
        $limits = config('buyingcore.rate_limits');

        // Coarse per-IP guard only. The precise lockout (failed attempts per login + IP, window-based
        // so it never locks an account permanently) is done in the login controller via
        // App\Support\LoginThrottle, so successful logins do not count against the limit.
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(30)
            ->by('login-ip:'.$request->ip())
            ->response($this->tooManyAttempts()));

        // Two-factor code entry and security-page changes: per account (pending sign-in or signed-in user) and per address.
        RateLimiter::for('two-factor', function (Request $request) use ($limits) {
            $who = $request->user()?->getKey() ?? \App\Support\PendingTwoFactor::userId($request) ?? 'none';

            return [
                Limit::perMinute((int) $limits['two_factor_per_minute'])->by('2fa:'.$who.'|'.$request->ip())
                    ->response($this->tooManyAttempts()),
                Limit::perMinute(30)->by('2fa-ip:'.$request->ip())->response($this->tooManyAttempts()),
            ];
        });

        RateLimiter::for('register', fn (Request $request) => Limit::perHour((int) $limits['register_per_hour'])
            ->by('register:'.$request->ip())
            ->response($this->tooManyAttempts()));

        RateLimiter::for('password-reset', fn (Request $request) => Limit::perHour((int) $limits['password_reset_per_hour'])
            ->by('pwreset:'.sha1(mb_strtolower((string) $request->input('email'))).'|'.$request->ip())
            ->response($this->tooManyAttempts()));

        // OTP limiters key on the account held in the SESSION (see PendingOtp), never on a posted email.
        RateLimiter::for('otp-verify', function (Request $request) use ($limits) {
            $who = PendingOtp::userId($request) ?? 'none';

            return [
                Limit::perMinute((int) $limits['otp_verify_per_minute'])->by('otp-verify:'.$who.'|'.$request->ip())
                    ->response($this->tooManyAttempts()),
                Limit::perMinute(30)->by('otp-verify-ip:'.$request->ip())->response($this->tooManyAttempts()),
            ];
        });

        RateLimiter::for('otp-resend', function (Request $request) use ($limits) {
            $who = PendingOtp::userId($request) ?? 'none';

            return [
                Limit::perHour((int) $limits['otp_resend_per_hour'])->by('otp-resend:'.$who.'|'.$request->ip())
                    ->response($this->tooManyAttempts()),
                Limit::perHour(20)->by('otp-resend-ip:'.$request->ip())->response($this->tooManyAttempts()),
            ];
        });

        RateLimiter::for('order-submit', fn (Request $request) => Limit::perMinute((int) $limits['order_submit_per_minute'])
            ->by('order:'.($request->user()?->getKey() ?? $request->ip()))
            ->response($this->tooManyAttempts('You are submitting orders too quickly. Please wait a moment and try again.')));

        RateLimiter::for('message-send', fn (Request $request) => Limit::perMinute((int) $limits['message_send_per_minute'])
            ->by('message:'.($request->user()?->getKey() ?? $request->ip()))
            ->response($this->tooManyAttempts('You are sending messages too quickly. Please wait a moment.')));

        RateLimiter::for('tracking-lookup', fn (Request $request) => Limit::perMinute((int) $limits['tracking_lookup_per_minute'])
            ->by('tracking:'.$request->ip())
            ->response($this->tooManyAttempts('Too many tracking lookups. Please wait a minute and try again.')));

        RateLimiter::for('assistant', function (Request $request) {
            $key = 'assistant:'.($request->user()?->getKey() ?? $request->ip());

            return [
                Limit::perMinute((int) config('assistant.rate_limit_per_minute'))->by($key)
                    ->response($this->tooManyAttempts('The assistant is receiving too many requests. Please wait a minute.')),
                Limit::perDay((int) config('assistant.rate_limit_per_day'))->by($key.'|day')
                    ->response($this->tooManyAttempts('You have reached the daily assistant limit. Please try again tomorrow.')),
            ];
        });
    }

    /**
     * Friendly 429 handling: a form POST goes back with a flash message, JSON gets a JSON body.
     * The Retry-After header is preserved.
     */
    private function tooManyAttempts(string $message = 'Too many attempts. Please wait a while and try again.'): \Closure
    {
        return function (Request $request, array $headers) use ($message) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 429, $headers);
            }

            return back(fallback: '/')->withInput($request->except(['password', 'password_confirmation']))
                ->with('error', $message)
                ->withHeaders($headers);
        };
    }
}
