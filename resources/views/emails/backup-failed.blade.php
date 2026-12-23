<x-mail::message>
# {{ $what }} failed

{{ $reason }}

Nothing was lost by this message: it only tells you the job did not finish. Log in to the server,
run `php artisan buyingcore:doctor` and check `storage/logs/laravel.log`.

Until this is fixed, your newest good backup is older than it should be.
</x-mail::message>
