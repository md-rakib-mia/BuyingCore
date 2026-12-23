<?php

namespace App\Services;

use App\Models\Delivery;
use App\Models\ExportShipment;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\QcInspection;
use App\Models\Setting;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

/**
 * Builds the data for printable documents (order slip, delivery challan, invoice, report) and turns
 * the same Blade views into PDF bytes. The HTML view and the PDF share one template, so what a user
 * prints and what they download cannot drift apart.
 *
 * PDF font limitation: dompdf's bundled fonts (DejaVu Sans) have no Bengali glyphs and dompdf does
 * not shape Bengali conjuncts. Names or addresses typed in Bangla script will not render correctly in
 * PDFs; the printable HTML page (browser Print / Save as PDF) renders them properly. Amounts in PDFs
 * use "BDT" because the Taka sign is missing from the bundled fonts. See docs/MANUAL_SETUP.md.
 */
class DocumentService
{
    public function __construct(private readonly AmountInWords $words)
    {
    }

    /** @return array<string, mixed> */
    public function orderSlip(Order $order, bool $pdf = false): array
    {
        $order->loadMissing('items', 'customer');

        return $this->base($pdf) + [
            'order' => $order,
            'items' => $order->items,
            'totalQuantity' => $order->totalQuantity(),
            'totalAmount' => $order->totalAmount(),
        ];
    }

    /** @return array<string, mixed> */
    public function challan(Delivery $delivery, bool $pdf = false): array
    {
        $delivery->loadMissing('order', 'items.orderItem');

        return $this->base($pdf) + [
            'delivery' => $delivery,
            'order' => $delivery->order,
            'lines' => $delivery->items,
        ];
    }

    /** @return array<string, mixed> */
    public function invoice(Invoice $invoice, bool $pdf = false): array
    {
        $invoice->loadMissing('items', 'payments', 'customer', 'order', 'preparer', 'checker', 'authorizer');

        return $this->base($pdf) + [
            'invoice' => $invoice,
            'items' => $invoice->items,
            'payments' => $invoice->payments->sortBy('payment_date'),
            'balance' => $invoice->balance(),
            'amountInWords' => $this->words->toWords($invoice->total),
        ];
    }

    /** Shared data for the four export documents. Amounts are in the L/C currency; words use that currency. @return array<string, mixed> */
    public function shipmentDocument(ExportShipment $shipment, bool $pdf = false): array
    {
        $shipment->loadMissing('lines', 'packingRows', 'exportLc', 'order');

        $lines = $shipment->lines;

        return $this->base($pdf) + [
            'shipment' => $shipment,
            'lc' => $shipment->exportLc,
            'lines' => $lines,
            'rows' => $shipment->packingRows,
            'totals' => $shipment->packingTotals(),
            'totalQuantity' => $shipment->totalQuantity(),
            'cur' => fn ($amount) => $shipment->currency.' '.number_format((float) $amount, 2, '.', ','),
            'amountInWords' => $this->words->toCommercialWords((string) $shipment->total, $shipment->currency),
            'isDraft' => $shipment->isDraft(),
        ];
    }

    /** @return array<string, mixed> */
    public function qcReport(QcInspection $inspection, bool $pdf = false): array
    {
        $inspection->loadMissing('order', 'orderItem', 'inspector', 'defects');

        return $this->base($pdf) + ['inspection' => $inspection, 'order' => $inspection->order, 'defects' => $inspection->defects];
    }

    /**
     * @param  array<int, string>  $columns
     * @param  array<int, array<int, string|int|float|null>>  $rows
     * @param  array<string, string>  $filters  label => value, shown under the title
     * @return array<string, mixed>
     */
    public function report(string $title, array $columns, array $rows, array $filters = [], bool $pdf = false): array
    {
        return $this->base($pdf) + [
            'title' => $title,
            'columns' => $columns,
            'rows' => $rows,
            'filters' => $filters,
            'generatedAt' => now()->format('d M Y H:i'),
        ];
    }

    /** @param  array<string, mixed>  $data  Built with $pdf = true. */
    public function pdf(string $view, array $data, string $paper = 'a4', string $orientation = 'portrait'): string
    {
        return Pdf::loadView($view, $data)
            ->setPaper($paper, $orientation)
            ->setOptions([
                'isRemoteEnabled' => false,   // never fetch URLs while rendering (SSRF)
                'isPhpEnabled' => false,
                'isHtml5ParserEnabled' => true,
                'defaultFont' => 'DejaVu Sans',
            ])
            ->output();
    }

    public function pdfResponse(string $bytes, string $filename, bool $inline = false): Response
    {
        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.$this->safeName($filename).'.pdf"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Keeps only characters that are safe in a download name (numbers contain letters, digits and dashes). */
    public function safeName(string $name): string
    {
        $clean = preg_replace('/[^A-Za-z0-9._-]+/', '_', $name) ?? '';

        return trim($clean, '._') === '' ? 'document' : $clean;
    }

    /** @return array<string, mixed> */
    private function base(bool $pdf): array
    {
        return [
            'pdf' => $pdf,
            'company' => [
                'name' => (string) Setting::get('company_name', config('buyingcore.name')),
                'address' => (string) Setting::get('company_address', ''),
                'phone' => (string) Setting::get('company_phone', ''),
                'email' => (string) Setting::get('company_email', ''),
                'footer' => (string) Setting::get('invoice_footer', ''),
            ],
            // The Taka sign is not in dompdf's bundled fonts, so PDFs use "BDT ".
            'money' => fn ($amount) => Money::format($amount, $pdf ? 'BDT ' : Money::SYMBOL),
        ];
    }
}
