<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Mail-testing procedure: see docs/MANUAL_SETUP.md. */
class TestMailCommand extends Command
{
    protected $signature = 'buyingcore:test-mail {to : Recipient email address}';

    protected $description = 'Send a plain test email with the current mail settings';

    public function handle(): int
    {
        $to = (string) $this->argument('to');

        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $this->error('That is not a valid email address.');

            return self::INVALID;
        }

        $mailer = (string) config('mail.default');
        $this->line("Mailer: {$mailer}, host: ".(config("mail.mailers.{$mailer}.host") ?: '(n/a)'));

        try {
            Mail::raw('This is a test message from BuyingCore. If you can read it, your mail settings work.', function ($message) use ($to) {
                $message->to($to)->subject('BuyingCore test email');
            });
        } catch (Throwable $e) {
            $this->error('The mail server rejected the message or could not be reached: '.$e::class);
            $this->line('Check MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD and MAIL_SCHEME in .env, then run "php artisan config:clear".');

            return self::FAILURE;
        }

        $this->info('The message was handed to the mail server. This does NOT prove it reached the inbox: check the inbox and the spam folder.');

        if (in_array($mailer, ['log', 'array'], true)) {
            $this->warn("MAIL_MAILER={$mailer} does not send real email.");
        }

        return self::SUCCESS;
    }
}
