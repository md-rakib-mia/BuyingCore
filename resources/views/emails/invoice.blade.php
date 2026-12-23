<x-mail::message>
# Invoice {{ $invoiceNumber }}

Hello {{ $customerName }},

Your invoice is attached as a PDF.

- **Invoice:** {{ $invoiceNumber }}
- **Total:** {{ $totalFormatted }}
@if($dueDate)
- **Due date:** {{ $dueDate }}
@endif

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
