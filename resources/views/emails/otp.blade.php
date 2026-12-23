<x-mail::message>
# Verify your email

Hello {{ $name }},

Use this code to finish creating your BuyingCore account:

<x-mail::panel>
## {{ $code }}
</x-mail::panel>

The code expires in {{ $expiresInMinutes }} minutes and works once. If you did not register, you can ignore this message. No one from BuyingCore will ever ask you for this code.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
