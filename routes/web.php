<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\AssistantController;
use App\Http\Controllers\Auth;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\Customer;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\Payments;
use App\Http\Controllers\Supplier;
use App\Http\Controllers\TrackingController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public site
|--------------------------------------------------------------------------
*/
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/products', [CatalogController::class, 'index'])->name('catalog.index');
Route::get('/products/{slug}', [CatalogController::class, 'show'])->name('catalog.show');
Route::get('/track', [TrackingController::class, 'show'])->middleware('throttle:tracking-lookup')->name('tracking.show');
Route::get('/terms', [PageController::class, 'terms'])->name('terms');

/*
|--------------------------------------------------------------------------
| Authentication
|--------------------------------------------------------------------------
*/
Route::middleware('guest')->group(function () {
    Route::get('/register', [Auth\RegisterController::class, 'create'])->name('register');
    Route::post('/register', [Auth\RegisterController::class, 'store'])->middleware('throttle:register');

    // Cache-safe redirect (avoids Closure serialization failure during `php artisan route:cache`)
    Route::redirect('/supplier/login', '/login?portal=supplier')->name('supplier.login');

    Route::get('/login', [Auth\LoginController::class, 'create'])->name('login');
    Route::post('/login', [Auth\LoginController::class, 'store'])->middleware('throttle:login');
    Route::get('/two-factor', [Auth\TwoFactorChallengeController::class, 'show'])->name('two-factor.challenge');
    Route::post('/two-factor', [Auth\TwoFactorChallengeController::class, 'verify'])->middleware('throttle:two-factor')->name('two-factor.verify');
    Route::post('/two-factor/cancel', [Auth\TwoFactorChallengeController::class, 'cancel'])->name('two-factor.cancel');

    Route::get('/forgot-password', [Auth\PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [Auth\PasswordResetController::class, 'email'])->middleware('throttle:password-reset')->name('password.email');
    Route::get('/reset-password/{token}', [Auth\PasswordResetController::class, 'show'])->name('password.reset');
    Route::post('/reset-password', [Auth\PasswordResetController::class, 'update'])->middleware('throttle:password-reset')->name('password.update');
});

// Email verification works on the account held in the session (see App\Support\PendingOtp).
Route::get('/verify-email', [Auth\OtpController::class, 'show'])->name('verification.notice');
Route::post('/verify-email', [Auth\OtpController::class, 'verify'])->middleware('throttle:otp-verify')->name('verification.verify');
Route::post('/verify-email/resend', [Auth\OtpController::class, 'resend'])->middleware('throttle:otp-resend')->name('verification.resend');

Route::post('/logout', [Auth\LoginController::class, 'destroy'])->middleware('auth')->name('logout');

/*
|--------------------------------------------------------------------------
| Signed-in area shared by every role
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'active', 'password.changed', 'two-factor'])->group(function () {
    Route::get('/password/change', [Auth\PasswordChangeController::class, 'edit'])->name('password.force');
    Route::put('/password/change', [Auth\PasswordChangeController::class, 'update'])->name('password.force.update');

    Route::get('/assistant/latest', [AssistantController::class, 'latest'])->name('assistant.latest');
    Route::get('/assistant/conversations/{conversation}', [AssistantController::class, 'history'])->whereNumber('conversation')->name('assistant.history');
    Route::post('/assistant/ask', [AssistantController::class, 'ask'])->middleware('throttle:assistant')->name('assistant.ask');
});

/*
|--------------------------------------------------------------------------
| Customer area (/account)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'active', 'password.changed', 'role:customer'])->prefix('account')->name('customer.')->group(function () {
    Route::get('/', [Customer\DashboardController::class, 'index'])->name('dashboard');

    Route::get('/orders', [Customer\OrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/new', [Customer\OrderController::class, 'create'])->name('orders.create');
    Route::post('/orders', [Customer\OrderController::class, 'store'])->middleware('throttle:order-submit')->name('orders.store');
    Route::get('/orders/{orderNumber}', [Customer\OrderController::class, 'show'])->name('orders.show');
    Route::get('/orders/{orderNumber}/slip', [Customer\OrderController::class, 'slip'])->name('orders.slip');
    Route::get('/orders/{orderNumber}/slip.pdf', [Customer\OrderController::class, 'slipPdf'])->name('orders.slip.pdf');
    Route::post('/orders/{orderNumber}/cancel', [Customer\OrderController::class, 'cancel'])->name('orders.cancel');

    Route::get('/enquiries', [Customer\EnquiryController::class, 'index'])->name('enquiries.index');
    Route::get('/enquiries/new', [Customer\EnquiryController::class, 'create'])->name('enquiries.create');
    Route::post('/enquiries', [Customer\EnquiryController::class, 'store'])->middleware('throttle:order-submit')->name('enquiries.store');
    Route::get('/enquiries/{enquiryNumber}', [Customer\EnquiryController::class, 'show'])->name('enquiries.show');
    Route::post('/enquiries/{enquiryNumber}/withdraw', [Customer\EnquiryController::class, 'withdraw'])->name('enquiries.withdraw');

    Route::get('/quotations/{quotationNumber}', [Customer\QuotationController::class, 'show'])->name('quotations.show');
    Route::post('/quotations/{quotationNumber}/decide', [Customer\QuotationController::class, 'decide'])->name('quotations.decide');

    Route::get('/invoices', [Customer\InvoiceController::class, 'index'])->name('invoices.index');
    Route::get('/invoices/{invoiceNumber}', [Customer\InvoiceController::class, 'show'])->name('invoices.show');
    Route::get('/invoices/{invoiceNumber}/pdf', [Customer\InvoiceController::class, 'pdf'])->name('invoices.pdf');
    Route::post('/invoices/{invoiceNumber}/pay', [Customer\OnlinePaymentController::class, 'start'])->middleware('throttle:10,1')->name('invoices.pay');

    Route::get('/deliveries/{challanNumber}/challan.pdf', [Customer\DeliveryController::class, 'challan'])->name('deliveries.challan');

    Route::get('/messages', [Customer\MessageController::class, 'index'])->name('messages.index');
    Route::post('/messages', [Customer\MessageController::class, 'store'])->middleware('throttle:message-send')->name('messages.store');
    Route::get('/messages/poll', [Customer\MessageController::class, 'poll'])->middleware('throttle:60,1')->name('messages.poll');

    Route::get('/notifications', [Customer\NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [Customer\NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('/notifications/{id}/read', [Customer\NotificationController::class, 'read'])->name('notifications.read');

    Route::get('/profile', [Customer\ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [Customer\ProfileController::class, 'update'])->name('profile.update');
});

/*
|--------------------------------------------------------------------------
| Payment provider callbacks (SSLCommerz, aamarPay). No session, no cookies,
| no CSRF: the request comes from the gateway or from a cross-site redirect,
| and OnlinePaymentService believes nothing in it without asking the gateway.
|--------------------------------------------------------------------------
*/
foreach (['sslcommerz', 'aamarpay'] as $provider) {
    Route::prefix('payments/'.$provider)->name('payments.'.$provider.'.')
        ->withoutMiddleware([
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\AuthenticateSession::class,
            \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
        ])
        ->middleware('throttle:120,1')
        ->group(function () {
            Route::post('/success', [Payments\GatewayCallbackController::class, 'success'])->name('success');
            // fail and cancel: some providers send the customer back with a plain link (GET), which only redirects.
            Route::match(['get', 'post'], '/fail', [Payments\GatewayCallbackController::class, 'fail'])->name('fail');
            Route::match(['get', 'post'], '/cancel', [Payments\GatewayCallbackController::class, 'cancel'])->name('cancel');
            Route::post('/ipn', [Payments\GatewayCallbackController::class, 'ipn'])->name('ipn');
        });
}

/*
|--------------------------------------------------------------------------
| Supplier portal (/supplier): a supplier's own purchase orders only
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'active', 'password.changed', 'role:supplier'])->prefix('supplier')->name('supplier.')->group(function () {
    Route::get('/', [Supplier\PortalController::class, 'dashboard'])->name('dashboard');
    Route::get('/orders/{purchaseOrder}', [Supplier\PortalController::class, 'show'])->whereNumber('purchaseOrder')->name('orders.show');
    Route::post('/orders/{purchaseOrder}/confirm', [Supplier\PortalController::class, 'confirm'])->whereNumber('purchaseOrder')->middleware('throttle:30,1')->name('orders.confirm');
});

/*
|--------------------------------------------------------------------------
| Admin panel (/admin). Each module is guarded by role AND permission middleware;
| controllers authorize again with Policies, and queries are scoped in PHP.
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'active', 'password.changed', 'two-factor', 'role:owner_admin,admin,staff'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/security', [Admin\SecurityController::class, 'show'])->name('security.show');
    Route::post('/security/two-factor', [Admin\SecurityController::class, 'start'])->middleware('throttle:two-factor')->name('security.start');
    Route::delete('/security/two-factor/pending', [Admin\SecurityController::class, 'cancel'])->middleware('throttle:two-factor')->name('security.cancel');
    Route::post('/security/two-factor/confirm', [Admin\SecurityController::class, 'confirm'])->middleware('throttle:two-factor')->name('security.confirm');
    Route::delete('/security/two-factor', [Admin\SecurityController::class, 'disable'])->middleware('throttle:two-factor')->name('security.disable');
    Route::post('/security/recovery-codes', [Admin\SecurityController::class, 'recoveryCodes'])->middleware('throttle:two-factor')->name('security.recovery-codes');

    Route::get('/', [Admin\DashboardController::class, 'index'])->name('dashboard');

    Route::middleware('permission:orders')->group(function () {
        Route::get('/orders', [Admin\OrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/export', [Admin\OrderController::class, 'export'])->middleware('throttle:20,1')->name('orders.export');
        Route::post('/orders/bulk-status', [Admin\OrderController::class, 'bulkStatus'])->middleware('throttle:30,1')->name('orders.bulk-status');
        Route::get('/orders/{order}', [Admin\OrderController::class, 'show'])->whereNumber('order')->name('orders.show');
        Route::get('/orders/{order}/edit', [Admin\OrderController::class, 'edit'])->whereNumber('order')->name('orders.edit');
        Route::put('/orders/{order}', [Admin\OrderController::class, 'update'])->whereNumber('order')->name('orders.update');
        Route::post('/orders/{order}/status', [Admin\OrderController::class, 'status'])->whereNumber('order')->name('orders.status');
        Route::post('/orders/{order}/cancel', [Admin\OrderController::class, 'cancel'])->whereNumber('order')->name('orders.cancel');
        Route::post('/orders/{order}/factory', [Admin\OrderFactoryController::class, 'update'])->whereNumber('order')->name('orders.factory');
        Route::get('/orders/{order}/slip', [Admin\OrderController::class, 'slip'])->whereNumber('order')->name('orders.slip');
        Route::get('/orders/{order}/slip.pdf', [Admin\OrderController::class, 'slipPdf'])->whereNumber('order')->name('orders.slip.pdf');

        // Time & Action calendar
        Route::get('/ta', [Admin\TaController::class, 'index'])->name('ta.index');
        Route::post('/orders/{order}/ta/generate', [Admin\TaController::class, 'generate'])->whereNumber('order')->name('ta.generate');
        Route::post('/orders/{order}/ta', [Admin\TaController::class, 'store'])->whereNumber('order')->name('ta.store');
        Route::put('/ta/{milestone}', [Admin\TaController::class, 'update'])->whereNumber('milestone')->name('ta.update');
        Route::post('/ta/{milestone}/complete', [Admin\TaController::class, 'complete'])->whereNumber('milestone')->name('ta.complete');
        Route::post('/ta/{milestone}/reopen', [Admin\TaController::class, 'reopen'])->whereNumber('milestone')->name('ta.reopen');
        Route::delete('/ta/{milestone}', [Admin\TaController::class, 'destroy'])->whereNumber('milestone')->name('ta.destroy');
    });

    Route::middleware('permission:production')->group(function () {
        Route::get('/production', [Admin\ProductionController::class, 'index'])->name('production.index');
        Route::get('/orders/{order}/production', [Admin\ProductionController::class, 'show'])->whereNumber('order')->name('production.show');
        Route::post('/orders/{order}/production', [Admin\ProductionController::class, 'store'])->whereNumber('order')->name('production.store');
        Route::put('/production/{entry}', [Admin\ProductionController::class, 'update'])->whereNumber('entry')->name('production.update');
        Route::delete('/production/{entry}', [Admin\ProductionController::class, 'destroy'])->whereNumber('entry')->name('production.destroy');
    });

    Route::middleware('permission:deliveries')->group(function () {
        Route::get('/deliveries', [Admin\DeliveryController::class, 'index'])->name('deliveries.index');
        Route::get('/orders/{order}/deliveries/create', [Admin\DeliveryController::class, 'create'])->whereNumber('order')->name('deliveries.create');
        Route::post('/orders/{order}/deliveries', [Admin\DeliveryController::class, 'store'])->whereNumber('order')->name('deliveries.store');
        Route::get('/deliveries/{delivery}', [Admin\DeliveryController::class, 'show'])->whereNumber('delivery')->name('deliveries.show');
        Route::get('/deliveries/{delivery}/edit', [Admin\DeliveryController::class, 'edit'])->whereNumber('delivery')->name('deliveries.edit');
        Route::put('/deliveries/{delivery}', [Admin\DeliveryController::class, 'update'])->whereNumber('delivery')->name('deliveries.update');
        Route::post('/deliveries/{delivery}/status', [Admin\DeliveryController::class, 'status'])->whereNumber('delivery')->name('deliveries.status');
        Route::get('/deliveries/{delivery}/challan', [Admin\DeliveryController::class, 'challan'])->whereNumber('delivery')->name('deliveries.challan');
        Route::get('/deliveries/{delivery}/challan.pdf', [Admin\DeliveryController::class, 'challanPdf'])->whereNumber('delivery')->name('deliveries.challan.pdf');
    });

    Route::middleware('permission:invoices')->group(function () {
        Route::get('/invoices', [Admin\InvoiceController::class, 'index'])->name('invoices.index');
        Route::get('/orders/{order}/invoices/create', [Admin\InvoiceController::class, 'create'])->whereNumber('order')->name('invoices.create');
        Route::post('/orders/{order}/invoices', [Admin\InvoiceController::class, 'store'])->whereNumber('order')->name('invoices.store');
        Route::get('/invoices/{invoice}', [Admin\InvoiceController::class, 'show'])->whereNumber('invoice')->name('invoices.show');
        Route::get('/invoices/{invoice}/edit', [Admin\InvoiceController::class, 'edit'])->whereNumber('invoice')->name('invoices.edit');
        Route::put('/invoices/{invoice}', [Admin\InvoiceController::class, 'update'])->whereNumber('invoice')->name('invoices.update');
        Route::post('/invoices/{invoice}/issue', [Admin\InvoiceController::class, 'issue'])->whereNumber('invoice')->name('invoices.issue');
        Route::post('/invoices/{invoice}/cancel', [Admin\InvoiceController::class, 'cancel'])->whereNumber('invoice')->name('invoices.cancel');
        Route::post('/invoices/{invoice}/email', [Admin\InvoiceController::class, 'email'])->whereNumber('invoice')->name('invoices.email');
        Route::get('/invoices/{invoice}/print', [Admin\InvoiceController::class, 'html'])->whereNumber('invoice')->name('invoices.print');
        Route::get('/invoices/{invoice}/pdf', [Admin\InvoiceController::class, 'pdf'])->whereNumber('invoice')->name('invoices.pdf');
    });

    Route::get('/online-payments', [Admin\OnlinePaymentController::class, 'index'])->middleware('permission:payments')->name('online-payments.index');
    Route::post('/invoices/{invoice}/payments', [Admin\PaymentController::class, 'store'])->whereNumber('invoice')->middleware('permission:payments')->name('payments.store');
    Route::post('/invoices/{invoice}/payments/{payment}/reverse', [Admin\PaymentController::class, 'reverse'])->whereNumber(['invoice', 'payment'])->middleware('permission:payments')->name('payments.reverse');

    Route::middleware('permission:orders,invoices')->group(function () {
        Route::get('/follow-ups', [Admin\FollowUpController::class, 'index'])->name('followups.index');
        Route::post('/follow-ups', [Admin\FollowUpController::class, 'store'])->name('followups.store');
        Route::patch('/follow-ups/{task}', [Admin\FollowUpController::class, 'update'])->whereNumber('task')->name('followups.update');
    });

    Route::middleware('permission:customers')->group(function () {
        Route::get('/customers', [Admin\CustomerController::class, 'index'])->name('customers.index');
        Route::get('/customers/{customer}', [Admin\CustomerController::class, 'show'])->whereNumber('customer')->name('customers.show');
        Route::post('/customers/{customer}/toggle', [Admin\CustomerController::class, 'toggle'])->whereNumber('customer')->name('customers.toggle');
    });

    Route::middleware('permission:products')->group(function () {
        Route::get('/products', [Admin\ProductController::class, 'index'])->name('products.index');
        Route::get('/products/create', [Admin\ProductController::class, 'create'])->name('products.create');
        Route::post('/products', [Admin\ProductController::class, 'store'])->name('products.store');
        Route::get('/products/{product}/edit', [Admin\ProductController::class, 'edit'])->whereNumber('product')->name('products.edit');
        Route::put('/products/{product}', [Admin\ProductController::class, 'update'])->whereNumber('product')->name('products.update');
        Route::delete('/products/{product}', [Admin\ProductController::class, 'destroy'])->whereNumber('product')->name('products.destroy');
        Route::post('/products/{product}/stock', [Admin\ProductController::class, 'adjustStock'])->whereNumber('product')->name('products.stock');

        Route::get('/categories', [Admin\CategoryController::class, 'index'])->name('categories.index');
        Route::get('/categories/create', [Admin\CategoryController::class, 'create'])->name('categories.create');
        Route::post('/categories', [Admin\CategoryController::class, 'store'])->name('categories.store');
        Route::get('/categories/{category}/edit', [Admin\CategoryController::class, 'edit'])->whereNumber('category')->name('categories.edit');
        Route::put('/categories/{category}', [Admin\CategoryController::class, 'update'])->whereNumber('category')->name('categories.update');
        Route::delete('/categories/{category}', [Admin\CategoryController::class, 'destroy'])->whereNumber('category')->name('categories.destroy');
    });

    Route::middleware('permission:merchandising')->group(function () {
        Route::get('/enquiries', [Admin\EnquiryController::class, 'index'])->name('enquiries.index');
        Route::get('/enquiries/create', [Admin\EnquiryController::class, 'create'])->name('enquiries.create');
        Route::post('/enquiries', [Admin\EnquiryController::class, 'store'])->name('enquiries.store');
        Route::get('/enquiries/{enquiry}', [Admin\EnquiryController::class, 'show'])->whereNumber('enquiry')->name('enquiries.show');
        Route::get('/enquiries/{enquiry}/edit', [Admin\EnquiryController::class, 'edit'])->whereNumber('enquiry')->name('enquiries.edit');
        Route::put('/enquiries/{enquiry}', [Admin\EnquiryController::class, 'update'])->whereNumber('enquiry')->name('enquiries.update');
        Route::post('/enquiries/{enquiry}/review', [Admin\EnquiryController::class, 'review'])->whereNumber('enquiry')->name('enquiries.review');
        Route::post('/enquiries/{enquiry}/close', [Admin\EnquiryController::class, 'close'])->whereNumber('enquiry')->name('enquiries.close');

        Route::post('/enquiries/{enquiry}/styles', [Admin\StyleController::class, 'store'])->whereNumber('enquiry')->name('styles.store');
        Route::get('/styles/{style}/edit', [Admin\StyleController::class, 'edit'])->whereNumber('style')->name('styles.edit');
        Route::put('/styles/{style}', [Admin\StyleController::class, 'update'])->whereNumber('style')->name('styles.update');
        Route::delete('/styles/{style}', [Admin\StyleController::class, 'destroy'])->whereNumber('style')->name('styles.destroy');

        Route::get('/styles/{style}/costing', [Admin\CostingController::class, 'edit'])->whereNumber('style')->name('costings.edit');
        Route::put('/styles/{style}/costing', [Admin\CostingController::class, 'update'])->whereNumber('style')->name('costings.update');

        Route::get('/styles/{style}/techpack', [Admin\StyleTechPackController::class, 'edit'])->whereNumber('style')->name('techpack.edit');
        Route::put('/styles/{style}/bom', [Admin\StyleTechPackController::class, 'saveBom'])->whereNumber('style')->name('techpack.bom');
        Route::post('/styles/{style}/files', [Admin\StyleTechPackController::class, 'upload'])->whereNumber('style')->name('techpack.upload');
        Route::get('/style-files/{file}', [Admin\StyleTechPackController::class, 'download'])->whereNumber('file')->name('techpack.download');
        Route::delete('/style-files/{file}', [Admin\StyleTechPackController::class, 'destroy'])->whereNumber('file')->name('techpack.delete');

        Route::post('/styles/{style}/samples', [Admin\SampleController::class, 'store'])->whereNumber('style')->name('samples.store');
        Route::post('/samples/{sample}/status', [Admin\SampleController::class, 'status'])->whereNumber('sample')->name('samples.status');

        Route::get('/quotations', [Admin\QuotationController::class, 'index'])->name('quotations.index');
        Route::get('/enquiries/{enquiry}/quotations/create', [Admin\QuotationController::class, 'create'])->whereNumber('enquiry')->name('quotations.create');
        Route::post('/enquiries/{enquiry}/quotations', [Admin\QuotationController::class, 'store'])->whereNumber('enquiry')->name('quotations.store');
        Route::get('/quotations/{quotation}', [Admin\QuotationController::class, 'show'])->whereNumber('quotation')->name('quotations.show');
        Route::get('/quotations/{quotation}/edit', [Admin\QuotationController::class, 'edit'])->whereNumber('quotation')->name('quotations.edit');
        Route::put('/quotations/{quotation}', [Admin\QuotationController::class, 'update'])->whereNumber('quotation')->name('quotations.update');
        Route::post('/quotations/{quotation}/send', [Admin\QuotationController::class, 'send'])->whereNumber('quotation')->name('quotations.send');
        Route::post('/quotations/{quotation}/decide', [Admin\QuotationController::class, 'decide'])->whereNumber('quotation')->name('quotations.decide');
        Route::post('/quotations/{quotation}/convert', [Admin\QuotationController::class, 'convert'])->whereNumber('quotation')->middleware('permission:orders')->name('quotations.convert');
    });

    Route::middleware('permission:commercial')->group(function () {
        Route::get('/lc', [Admin\ExportLcController::class, 'index'])->name('lc.index');
        Route::get('/lc/create', [Admin\ExportLcController::class, 'create'])->name('lc.create');
        Route::post('/lc', [Admin\ExportLcController::class, 'store'])->name('lc.store');
        Route::get('/lc/{lc}', [Admin\ExportLcController::class, 'show'])->whereNumber('lc')->name('lc.show');
        Route::get('/lc/{lc}/edit', [Admin\ExportLcController::class, 'edit'])->whereNumber('lc')->name('lc.edit');
        Route::put('/lc/{lc}', [Admin\ExportLcController::class, 'update'])->whereNumber('lc')->name('lc.update');
        Route::post('/lc/{lc}/close', [Admin\ExportLcController::class, 'close'])->whereNumber('lc')->name('lc.close');
        Route::post('/lc/{lc}/cancel', [Admin\ExportLcController::class, 'cancel'])->whereNumber('lc')->name('lc.cancel');

        Route::post('/lc/{lc}/b2b', [Admin\BackToBackLcController::class, 'store'])->whereNumber('lc')->name('b2b.store');
        Route::put('/b2b/{b2b}', [Admin\BackToBackLcController::class, 'update'])->whereNumber('b2b')->name('b2b.update');
        Route::post('/b2b/{b2b}/settle', [Admin\BackToBackLcController::class, 'settle'])->whereNumber('b2b')->name('b2b.settle');
        Route::post('/b2b/{b2b}/cancel', [Admin\BackToBackLcController::class, 'cancel'])->whereNumber('b2b')->name('b2b.cancel');

        Route::get('/shipments', [Admin\ShipmentController::class, 'index'])->name('shipments.index');
        Route::get('/lc/{lc}/shipments/create', [Admin\ShipmentController::class, 'create'])->whereNumber('lc')->name('shipments.create');
        Route::post('/lc/{lc}/shipments', [Admin\ShipmentController::class, 'store'])->whereNumber('lc')->name('shipments.store');
        Route::get('/shipments/{shipment}', [Admin\ShipmentController::class, 'show'])->whereNumber('shipment')->name('shipments.show');
        Route::get('/shipments/{shipment}/edit', [Admin\ShipmentController::class, 'edit'])->whereNumber('shipment')->name('shipments.edit');
        Route::put('/shipments/{shipment}', [Admin\ShipmentController::class, 'update'])->whereNumber('shipment')->name('shipments.update');
        Route::post('/shipments/{shipment}/issue', [Admin\ShipmentController::class, 'issue'])->whereNumber('shipment')->name('shipments.issue');
        Route::post('/shipments/{shipment}/shipping', [Admin\ShipmentController::class, 'shipping'])->whereNumber('shipment')->name('shipments.shipping');
        Route::post('/shipments/{shipment}/cancel', [Admin\ShipmentController::class, 'cancel'])->whereNumber('shipment')->name('shipments.cancel');
        Route::get('/shipments/{shipment}/documents/{doc}', [Admin\ShipmentDocumentController::class, 'show'])->whereNumber('shipment')->where('doc', '[a-z-]+')->name('shipments.document');
        Route::get('/shipments/{shipment}/documents/{doc}.pdf', [Admin\ShipmentDocumentController::class, 'pdf'])->whereNumber('shipment')->where('doc', '[a-z-]+')->name('shipments.document.pdf');
    });

    Route::middleware('permission:suppliers')->group(function () {
        Route::get('/suppliers', [Admin\SupplierController::class, 'index'])->name('suppliers.index');
        Route::get('/suppliers/create', [Admin\SupplierController::class, 'create'])->name('suppliers.create');
        Route::post('/suppliers', [Admin\SupplierController::class, 'store'])->name('suppliers.store');
        Route::get('/suppliers/{supplier}', [Admin\SupplierController::class, 'show'])->whereNumber('supplier')->name('suppliers.show');
        Route::get('/suppliers/{supplier}/edit', [Admin\SupplierController::class, 'edit'])->whereNumber('supplier')->name('suppliers.edit');
        Route::put('/suppliers/{supplier}', [Admin\SupplierController::class, 'update'])->whereNumber('supplier')->name('suppliers.update');
        Route::post('/suppliers/{supplier}/capacity', [Admin\FactoryComplianceController::class, 'capacity'])->whereNumber('supplier')->name('suppliers.capacity');
        Route::post('/suppliers/{supplier}/certificates', [Admin\FactoryComplianceController::class, 'addCertificate'])->whereNumber('supplier')->name('suppliers.certificates.add');
        Route::delete('/suppliers/{supplier}/certificates/{certificate}', [Admin\FactoryComplianceController::class, 'removeCertificate'])->whereNumber(['supplier', 'certificate'])->name('suppliers.certificates.remove');
        Route::post('/suppliers/{supplier}/logins', [Admin\SupplierLoginController::class, 'store'])->whereNumber('supplier')->name('suppliers.logins.store');
        Route::post('/suppliers/{supplier}/logins/{login}/toggle', [Admin\SupplierLoginController::class, 'toggle'])->whereNumber(['supplier', 'login'])->name('suppliers.logins.toggle');
        Route::post('/suppliers/{supplier}/toggle', [Admin\SupplierController::class, 'toggle'])->whereNumber('supplier')->name('suppliers.toggle');

        Route::get('/materials', [Admin\MaterialController::class, 'index'])->name('materials.index');
        Route::get('/materials/create', [Admin\MaterialController::class, 'create'])->name('materials.create');
        Route::post('/materials', [Admin\MaterialController::class, 'store'])->name('materials.store');
        Route::get('/materials/{material}', [Admin\MaterialController::class, 'show'])->whereNumber('material')->name('materials.show');
        Route::get('/materials/{material}/edit', [Admin\MaterialController::class, 'edit'])->whereNumber('material')->name('materials.edit');
        Route::put('/materials/{material}', [Admin\MaterialController::class, 'update'])->whereNumber('material')->name('materials.update');
        Route::post('/materials/{material}/toggle', [Admin\MaterialController::class, 'toggle'])->whereNumber('material')->name('materials.toggle');
        Route::post('/materials/{material}/receive', [Admin\MaterialController::class, 'receive'])->whereNumber('material')->name('materials.receive');
        Route::post('/materials/{material}/issue', [Admin\MaterialController::class, 'issue'])->whereNumber('material')->name('materials.issue');
        Route::post('/materials/{material}/adjust', [Admin\MaterialController::class, 'adjust'])->whereNumber('material')->name('materials.adjust');

        Route::get('/purchases', [Admin\PurchaseOrderController::class, 'index'])->name('purchases.index');
        Route::get('/purchases/create', [Admin\PurchaseOrderController::class, 'create'])->name('purchases.create');
        Route::post('/purchases', [Admin\PurchaseOrderController::class, 'store'])->name('purchases.store');
        Route::get('/purchases/{purchaseOrder}', [Admin\PurchaseOrderController::class, 'show'])->whereNumber('purchaseOrder')->name('purchases.show');
        Route::get('/purchases/{purchaseOrder}/edit', [Admin\PurchaseOrderController::class, 'edit'])->whereNumber('purchaseOrder')->name('purchases.edit');
        Route::put('/purchases/{purchaseOrder}', [Admin\PurchaseOrderController::class, 'update'])->whereNumber('purchaseOrder')->name('purchases.update');
        Route::post('/purchases/{purchaseOrder}/place', [Admin\PurchaseOrderController::class, 'place'])->whereNumber('purchaseOrder')->name('purchases.place');
        Route::post('/purchases/{purchaseOrder}/receive', [Admin\PurchaseOrderController::class, 'receive'])->whereNumber('purchaseOrder')->name('purchases.receive');
        Route::post('/purchases/{purchaseOrder}/payments', [Admin\PurchaseOrderController::class, 'pay'])->whereNumber('purchaseOrder')->name('purchases.pay');
        Route::post('/purchases/{purchaseOrder}/cancel', [Admin\PurchaseOrderController::class, 'cancel'])->whereNumber('purchaseOrder')->name('purchases.cancel');
    });

    Route::middleware('permission:qc')->group(function () {
        Route::get('/qc', [Admin\QcController::class, 'index'])->name('qc.index');
        Route::get('/qc/create', [Admin\QcController::class, 'create'])->name('qc.create');
        Route::post('/qc', [Admin\QcController::class, 'store'])->name('qc.store');
        Route::get('/qc/aql/create', [Admin\QcController::class, 'createAql'])->name('qc.aql.create');
        Route::post('/qc/aql', [Admin\QcController::class, 'storeAql'])->name('qc.aql.store');
        Route::get('/qc/{inspection}/report', [Admin\QcController::class, 'report'])->whereNumber('inspection')->name('qc.report');
        Route::get('/qc/{inspection}/report.pdf', [Admin\QcController::class, 'reportPdf'])->whereNumber('inspection')->name('qc.report.pdf');
        Route::get('/qc/{inspection}', [Admin\QcController::class, 'show'])->whereNumber('inspection')->name('qc.show');
    });

    Route::middleware('permission:accounts')->group(function () {
        Route::get('/accounts', [Admin\AccountsController::class, 'index'])->name('accounts.index');
        Route::get('/expenses', [Admin\ExpenseController::class, 'index'])->name('expenses.index');
        Route::get('/expenses/create', [Admin\ExpenseController::class, 'create'])->name('expenses.create');
        Route::post('/expenses', [Admin\ExpenseController::class, 'store'])->name('expenses.store');
        Route::post('/expenses/{expense}/void', [Admin\ExpenseController::class, 'void'])->whereNumber('expense')->name('expenses.void');
    });

    Route::middleware('permission:messages')->group(function () {
        Route::get('/messages', [Admin\MessageController::class, 'index'])->name('messages.index');
        Route::get('/messages/{customer}', [Admin\MessageController::class, 'show'])->whereNumber('customer')->name('messages.show');
        Route::post('/messages/{customer}', [Admin\MessageController::class, 'reply'])->whereNumber('customer')->middleware('throttle:message-send')->name('messages.reply');
        Route::get('/messages/{customer}/poll', [Admin\MessageController::class, 'poll'])->whereNumber('customer')->middleware('throttle:60,1')->name('messages.poll');
    });

    Route::middleware('permission:reports')->group(function () {
        Route::get('/reports', [Admin\ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/{type}', [Admin\ReportController::class, 'show'])->where('type', '[a-z0-9_-]+')->name('reports.show');
    });

    Route::get('/audit-log', [Admin\AuditLogController::class, 'index'])->middleware('permission:audit_logs')->name('audit.index');

    Route::middleware('permission:settings')->group(function () {
        Route::get('/settings', [Admin\SettingsController::class, 'edit'])->name('settings.edit');
        Route::put('/settings', [Admin\SettingsController::class, 'update'])->name('settings.update');
    });

    Route::middleware('permission:staff')->group(function () {
        Route::get('/staff', [Admin\StaffController::class, 'index'])->name('staff.index');
        Route::get('/staff/create', [Admin\StaffController::class, 'create'])->name('staff.create');
        Route::post('/staff', [Admin\StaffController::class, 'store'])->name('staff.store');
        Route::get('/staff/{user}', [Admin\StaffController::class, 'show'])->whereNumber('user')->name('staff.show');
        Route::put('/staff/{user}/permissions', [Admin\StaffController::class, 'permissions'])->whereNumber('user')->name('staff.permissions');
        Route::post('/staff/{user}/toggle', [Admin\StaffController::class, 'toggle'])->whereNumber('user')->name('staff.toggle');
        Route::post('/staff/{user}/reset-password', [Admin\StaffController::class, 'resetPassword'])->whereNumber('user')->name('staff.reset-password');
        Route::post('/staff/{user}/reset-two-factor', [Admin\StaffController::class, 'resetTwoFactor'])->whereNumber('user')->name('staff.reset-two-factor');
    });
});