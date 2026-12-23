<?php

namespace App\Console\Commands;

use App\Services\OtpService;
use Illuminate\Console\Command;

class PurgeOtpCommand extends Command
{
    protected $signature = 'buyingcore:purge-otp';

    protected $description = 'Delete one-time codes that expired more than a day ago';

    public function handle(OtpService $otp): int
    {
        $this->info('Deleted '.$otp->purgeExpired().' expired code(s).');

        return self::SUCCESS;
    }
}
