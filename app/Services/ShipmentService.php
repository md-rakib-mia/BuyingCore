<?php

namespace App\Services;

use App\Models\ExportLc;
use App\Models\ExportPackingRow;
use App\Models\ExportShipment;
use App\Models\ExportShipmentLine;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Services\Concerns\CleansInput;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Export shipments: commercial invoice + packing list against an L/C.
 *
 * Rules (also in docs/ASSUMPTIONS.md). Every figure on the documents is calculated here, never typed:
 *  - Line amount = quantity x unit price (exact, minor units); subtotal, freight, insurance and total follow.
 *  - Currency is always the L/C's currency. FOB/FCA carry no freight or insurance, CFR carries freight only,
 *    CIF carries both (and they must be greater than zero).
 *  - Packing rows are runs of identical cartons. Pieces per carton must equal the size breakdown when one is given.
 *    Carton numbers may not overlap; to ISSUE they must run 1..N with no gaps; pieces packed per style and colour
 *    must equal the invoiced quantity exactly; gross weight may not be below net weight; CBM is rounded once
 *    from the summed cubic centimetres.
 *  - Only ISSUED and SHIPPED invoices use up the L/C. An invoice that would take the total past the L/C amount
 *    plus its tolerance is refused, both when a draft is saved and again, under a lock, when it is issued.
 *  - Issuing also needs an open L/C, today on or before the latest shipment date and the expiry date, and an
 *    invoice date between the L/C issue date and today.
 *  - A draft is fully editable. An issued invoice is locked; only the shipping details can be added. Marking it
 *    shipped needs the B/L number and the shipped-on-board date, which cannot be after the latest shipment date.
 *  - Cancelling needs a reason and releases the L/C value. The invoice number is never reused.
 *  - The L/C row is locked before any total is read (MySQL REPEATABLE READ; see docs/ASSUMPTIONS.md).
 *
 * Callers must authorize first (ShipmentPolicy); this class contains no permission checks.
 */
class ShipmentService
{
    use CleansInput;

    public const MAX_LINES = 50;
    public const MAX_PACKING_ROWS = 200;
    public const MAX_QUANTITY = 10_000_000;
    public const MAX_UNIT_PRICE_MINOR = 9_999_999; // 99,999.99 per piece

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CommercialNumberGenerator $numbers,
    ) {
    }

    /** Sensible starting values for the form. @return array<string, mixed> */
    public function defaults(ExportLc $lc): array
    {
        return [
            'exporter_name' => (string) Setting::get('company_name', ''),
            'exporter_address' => str_replace(["\r\n", "\n"], ', ', trim((string) Setting::get('company_address', ''))),
            'erc_number' => (string) Setting::get('erc_number', ''),
            'consignee_name' => (string) ($lc->customer?->name ?? ''),
            'port_of_loading' => 'Chattogram, Bangladesh',
            'incoterm' => 'FOB',
            'freight_term' => 'collect',
        ];
    }

    // ----------------------------------------------------------- draft

    /**
     * @param  array<string, mixed>  $data  header fields plus lines[] and packing[]
     *
     * @throws ValidationException
     */
    public function createDraft(ExportLc $lc, array $data, User $actor): ExportShipment
    {
        return DB::transaction(function () use ($lc, $data, $actor) {
            $locked = $this->lockLc($lc);
            $this->assertLcOpen($locked);

            $clean = $this->clean($data, $locked);
            $this->assertWithinLc($clean['totals']['total'], $locked, null);

            $shipment = new ExportShipment($clean['header']);
            $shipment->forceFill([
                'shipment_number' => $this->numbers->shipment(),
                'export_lc_id' => $locked->id,
                'customer_id' => $locked->customer_id,
                'currency' => $locked->currency,
                'status' => ExportShipment::STATUS_DRAFT,
                'created_by' => $actor->id,
            ] + $this->totalsColumns($clean['totals']))->save();

            $this->replaceChildren($shipment, $clean);

            $this->audit->log('shipment.created', $shipment, ['shipment_number' => $shipment->shipment_number, 'lc' => $locked->lc_number, 'total' => (string) $shipment->total, 'currency' => $shipment->currency], $actor);

            return $shipment;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function updateDraft(ExportShipment $shipment, array $data, User $actor): ExportShipment
    {
        return DB::transaction(function () use ($shipment, $data, $actor) {
            $lc = $this->lockLcId((int) $shipment->export_lc_id);
            $locked = $this->lockShipment($shipment);
            $this->assertDraft($locked);
            $this->assertLcOpen($lc);

            $clean = $this->clean($data, $lc);
            $this->assertWithinLc($clean['totals']['total'], $lc, $locked->id);

            $before = (string) $locked->total;
            $locked->fill($clean['header'])->forceFill($this->totalsColumns($clean['totals']))->save();
            $this->replaceChildren($locked, $clean);

            $this->audit->log('shipment.updated', $locked, ['shipment_number' => $locked->shipment_number, 'total_before' => $before, 'total_after' => (string) $locked->total], $actor);

            return $locked;
        });
    }

    // ----------------------------------------------------------- issue

    /**
     * What stops this shipment from being issued right now. Empty means it can be issued.
     *
     * @return list<string>
     */
    public function issueProblems(ExportShipment $shipment, ExportLc $lc): array
    {
        $shipment->loadMissing('lines', 'packingRows');
        $problems = [];

        if (! $lc->isOpen()) {
            $problems[] = 'The L/C is '.strtolower($lc->statusLabel()).'.';
        }

        if (today()->gt($lc->latest_shipment_date)) {
            $problems[] = 'The L/C latest shipment date ('.$lc->latest_shipment_date->format('d M Y').') has passed. Get the L/C amended by the buyer\'s bank, then update the date on the L/C record.';
        }

        if (today()->gt($lc->expiry_date)) {
            $problems[] = 'The L/C expired on '.$lc->expiry_date->format('d M Y').'.';
        }

        if ($shipment->invoice_date !== null) {
            if ($shipment->invoice_date->lt($lc->issue_date)) {
                $problems[] = 'The invoice date is before the L/C issue date ('.$lc->issue_date->format('d M Y').').';
            }
            if ($shipment->invoice_date->gt(today())) {
                $problems[] = 'The invoice date is in the future.';
            }
        }

        if ($shipment->lines->isEmpty()) {
            $problems[] = 'Add at least one invoice line.';
        }

        if ($shipment->packingRows->isEmpty()) {
            $problems[] = 'Add the packing list: every invoiced piece must be in a carton.';
        }

        $total = Money::toMinor((string) $shipment->total);
        $remaining = $lc->remainingMinor($shipment->id);

        if ($total > $remaining) {
            $problems[] = 'The invoice total '.Money::fromMinor($total).' '.$lc->currency.' is more than what is left on the L/C ('.Money::fromMinor($remaining).' '.$lc->currency.' including the tolerance).';
        }

        if ($shipment->packingRows->isNotEmpty()) {
            $problems = array_merge($problems, $this->cartonProblems($shipment), $this->quantityProblems($shipment));
        }

        return $problems;
    }

    /** @throws ValidationException */
    public function issue(ExportShipment $shipment, User $actor): ExportShipment
    {
        return DB::transaction(function () use ($shipment, $actor) {
            $lc = $this->lockLcId((int) $shipment->export_lc_id);
            $locked = $this->lockShipment($shipment);
            $this->assertDraft($locked);

            $locked->invoice_date ??= today();
            $problems = $this->issueProblems($locked, $lc);

            if ($problems !== []) {
                throw ValidationException::withMessages(['issue' => $problems]);
            }

            $locked->forceFill([
                'invoice_number' => $this->numbers->exportInvoice(),
                'invoice_date' => $locked->invoice_date,
                'status' => ExportShipment::STATUS_ISSUED,
            ])->save();

            $this->audit->log('shipment.issued', $locked, ['shipment_number' => $locked->shipment_number, 'invoice_number' => $locked->invoice_number, 'lc' => $lc->lc_number, 'total' => (string) $locked->total, 'currency' => $locked->currency], $actor);

            return $locked;
        });
    }

    // ----------------------------------------------------- shipping details

    /**
     * Adds booking, vessel, EXP and B/L details to an issued invoice, optionally marking it shipped.
     * A shipped invoice can still receive the bank's EXP details (they are often added late).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function recordShipping(ExportShipment $shipment, array $data, bool $markShipped, User $actor): ExportShipment
    {
        return DB::transaction(function () use ($shipment, $data, $markShipped, $actor) {
            $lc = $this->lockLcId((int) $shipment->export_lc_id);
            $locked = $this->lockShipment($shipment);

            if (! $locked->isIssued() && ! $locked->isShipped()) {
                throw ValidationException::withMessages(['status' => 'Shipping details can be added once the invoice is issued, and not after it is cancelled.']);
            }

            $errors = [];
            $values = [];

            $values['exp_number'] = $this->reference($data['exp_number'] ?? null, 'exp_number', 'EXP number', $errors);
            $values['exp_date'] = $this->parseDate($data['exp_date'] ?? null, 'exp_date', $errors)?->toDateString();
            $values['ad_bank'] = $this->text($data['ad_bank'] ?? null, 150);
            $values['marks_and_numbers'] = $this->text($data['marks_and_numbers'] ?? null, 200);

            if ($values['exp_date'] !== null && Carbon::parse($values['exp_date'])->gt(today())) {
                $errors['exp_date'] = 'The EXP date cannot be in the future.';
            }

            if ($locked->isIssued()) {
                $values['booking_number'] = $this->reference($data['booking_number'] ?? null, 'booking_number', 'booking number', $errors);
                $values['vessel'] = $this->text($data['vessel'] ?? null, 100);
                $values['voyage'] = $this->text($data['voyage'] ?? null, 40);
                $values['bl_number'] = $this->reference($data['bl_number'] ?? null, 'bl_number', 'B/L number', $errors);
                $blDate = $this->parseDate($data['bl_date'] ?? null, 'bl_date', $errors);
                $values['bl_date'] = $blDate?->toDateString();

                if ($markShipped) {
                    $values['bl_number'] === null && ! isset($errors['bl_number']) && $errors['bl_number'] = 'Enter the B/L number from the shipping line.';
                    $blDate === null && ! isset($errors['bl_date']) && $errors['bl_date'] = 'Enter the shipped-on-board date.';
                }

                if ($blDate !== null) {
                    if ($blDate->gt(today())) {
                        $errors['bl_date'] = 'The shipped-on-board date cannot be in the future.';
                    } elseif ($locked->invoice_date !== null && $blDate->lt($locked->invoice_date)) {
                        $errors['bl_date'] = 'The shipped-on-board date cannot be before the invoice date ('.$locked->invoice_date->format('d M Y').').';
                    } elseif ($blDate->gt($lc->latest_shipment_date)) {
                        $errors['bl_date'] = 'The shipped-on-board date is after the L/C latest shipment date ('.$lc->latest_shipment_date->format('d M Y').'): the bank will treat this as a discrepancy. If the L/C was amended, update its dates first.';
                    }
                }
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $locked->forceFill($values);

            if ($markShipped && $locked->isIssued()) {
                $locked->status = ExportShipment::STATUS_SHIPPED;
            }

            $locked->save();

            $this->audit->log($markShipped ? 'shipment.shipped' : 'shipment.shipping_details', $locked, ['shipment_number' => $locked->shipment_number, 'bl_number' => $locked->bl_number, 'exp_number' => $locked->exp_number], $actor);

            return $locked;
        });
    }

    // ----------------------------------------------------------- cancel

    /** @throws ValidationException */
    public function cancel(ExportShipment $shipment, mixed $reason, User $actor): ExportShipment
    {
        $why = $this->text($reason, 255);

        if ($why === null) {
            throw ValidationException::withMessages(['reason' => 'Write why this shipment is being cancelled.']);
        }

        return DB::transaction(function () use ($shipment, $why, $actor) {
            $this->lockLcId((int) $shipment->export_lc_id);
            $locked = $this->lockShipment($shipment);

            if ($locked->isCancelled()) {
                throw ValidationException::withMessages(['reason' => 'This shipment is already cancelled.']);
            }

            $locked->forceFill(['status' => ExportShipment::STATUS_CANCELLED, 'status_reason' => $why])->save();
            $this->audit->log('shipment.cancelled', $locked, ['shipment_number' => $locked->shipment_number, 'invoice_number' => $locked->invoice_number, 'reason' => $why, 'released' => (string) $locked->total], $actor);

            return $locked;
        });
    }

    // ------------------------------------------------------- cleaning

    /**
     * @param  array<string, mixed>  $data
     * @return array{header: array<string, mixed>, lines: list<array<string, mixed>>, packing: list<array<string, mixed>>, totals: array<string, int>}
     *
     * @throws ValidationException
     */
    private function clean(array $data, ExportLc $lc): array
    {
        $errors = [];

        $header = $this->cleanHeader($data, $lc, $errors);
        $lines = $this->cleanLines((array) ($data['lines'] ?? []), $errors);
        $packing = $this->cleanPacking((array) ($data['packing'] ?? []), $lines, $errors);

        $totals = $this->totals($lines, $header, $errors);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $header['freight_amount'] = Money::fromMinor($totals['freight']);
        $header['insurance_amount'] = Money::fromMinor($totals['insurance']);

        return ['header' => $header, 'lines' => $lines, 'packing' => $packing, 'totals' => $totals];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $errors
     * @return array<string, mixed>
     */
    private function cleanHeader(array $data, ExportLc $lc, array &$errors): array
    {
        $required = [
            'exporter_name' => ['exporter name', 150], 'exporter_address' => ['exporter address', 255],
            'consignee_name' => ['consignee (buyer) name', 150], 'consignee_address' => ['consignee (buyer) address', 255],
            'country_of_destination' => ['country of destination', 80], 'port_of_loading' => ['port of loading', 100],
            'port_of_discharge' => ['port of discharge', 100],
        ];

        $out = [];

        foreach ($required as $field => [$label, $max]) {
            $out[$field] = $this->text($data[$field] ?? null, $max);
            $out[$field] === null && $errors[$field] = "Enter the {$label}.";
        }

        $out['erc_number'] = $this->text($data['erc_number'] ?? null, 40);
        $out['notify_party'] = $this->text($data['notify_party'] ?? null, 255);
        $out['buyer_po_number'] = $this->text($data['buyer_po_number'] ?? null, 60);

        $incoterm = strtoupper(trim((string) ($data['incoterm'] ?? '')));
        if (! array_key_exists($incoterm, ExportShipment::INCOTERMS)) {
            $errors['incoterm'] = 'Choose the incoterm.';
        }
        $out['incoterm'] = $incoterm;

        $freightTerm = (string) ($data['freight_term'] ?? '');
        if (! array_key_exists($freightTerm, ExportShipment::FREIGHT_TERMS)) {
            $errors['freight_term'] = 'Choose freight prepaid or collect.';
        }
        $out['freight_term'] = $freightTerm;

        // Freight and insurance depend on the incoterm.
        foreach (['freight_amount' => 'freight', 'insurance_amount' => 'insurance'] as $field => $label) {
            $raw = trim((string) ($data[$field] ?? ''));
            $out[$field] = '0.00';

            if ($raw === '') {
                continue;
            }

            if (! Money::isValidInput($raw)) {
                $errors[$field] = "Enter the {$label} as a number with at most two decimals.";
            } else {
                $out[$field] = Money::normalize($raw);
            }
        }

        $out['invoice_date'] = null;
        $invoiceDate = $this->parseDate($data['invoice_date'] ?? null, 'invoice_date', $errors);
        if ($invoiceDate !== null) {
            if ($invoiceDate->lt($lc->issue_date)) {
                $errors['invoice_date'] = 'The invoice date cannot be before the L/C issue date ('.$lc->issue_date->format('d M Y').').';
            } elseif ($invoiceDate->gt(today())) {
                $errors['invoice_date'] = 'The invoice date cannot be in the future.';
            }
            $out['invoice_date'] = $invoiceDate->toDateString();
        }

        $out['exchange_rate'] = null;
        $rate = trim((string) ($data['exchange_rate'] ?? ''));
        if ($rate !== '') {
            if ($lc->currency === 'BDT') {
                $errors['exchange_rate'] = 'An exchange rate is not needed: the L/C is already in BDT.';
            } elseif (! preg_match('/^\d{1,3}(\.\d{1,4})?$/', $rate) || (float) $rate <= 0) {
                $errors['exchange_rate'] = 'Enter the rate as BDT per 1 '.$lc->currency.' (up to 4 decimals, below 1000).';
            } else {
                $out['exchange_rate'] = number_format((float) $rate, 4, '.', '');
            }
        }

        $out['order_id'] = null;
        if (filled($data['order_id'] ?? null)) {
            $orderId = (int) $data['order_id'];
            if (! Order::query()->whereKey($orderId)->where('customer_id', $lc->customer_id)->exists()) {
                $errors['order_id'] = 'Choose one of this buyer\'s orders, or leave it empty.';
            } else {
                $out['order_id'] = $orderId;
            }
        }

        return $out;
    }

    /**
     * @param  array<int|string, mixed>  $rows
     * @param  array<string, string>  $errors
     * @return list<array<string, mixed>>
     */
    private function cleanLines(array $rows, array &$errors): array
    {
        $lines = [];
        $seen = [];

        foreach (array_values($rows) as $i => $row) {
            $row = (array) $row;

            if ($this->blank($row)) {
                continue;
            }

            if (count($lines) >= self::MAX_LINES) {
                $errors['lines'] = 'An invoice can have at most '.self::MAX_LINES.' lines.';
                break;
            }

            $n = $i + 1;
            $key = "lines.{$i}.";
            $local = [];

            $style = strtoupper((string) ($this->text($row['style_no'] ?? null, 40) ?? ''));
            $style === '' && $local['style_no'] = "Line {$n}: enter the style number.";

            $description = $this->text($row['description'] ?? null, 200);
            $description === null && $local['description'] = "Line {$n}: describe the goods.";

            $color = (string) ($this->text($row['color'] ?? null, 40) ?? '');

            $hs = $this->text($row['hs_code'] ?? null, 15);
            if ($hs !== null && ! preg_match('/^[0-9][0-9.]{3,14}$/', $hs)) {
                $local['hs_code'] = "Line {$n}: the HS code has digits and dots only (for example 6105.10).";
            }

            $qty = $this->positiveInt($row['quantity'] ?? null, 'quantity', $local, self::MAX_QUANTITY, 'quantity');
            isset($local['quantity']) && $local['quantity'] = "Line {$n}: ".lcfirst($local['quantity']);

            $price = null;
            $priceRaw = trim((string) ($row['unit_price'] ?? ''));
            if (! Money::isValidInput($priceRaw) || Money::toMinor($priceRaw) <= 0) {
                $local['unit_price'] = "Line {$n}: enter the unit price as a number above zero with at most two decimals.";
            } elseif (Money::toMinor($priceRaw) > self::MAX_UNIT_PRICE_MINOR) {
                $local['unit_price'] = "Line {$n}: the unit price is too large (limit 99,999.99).";
            } else {
                $price = Money::normalize($priceRaw);
            }

            $unique = strtolower($style.'|'.$color);
            if ($style !== '' && isset($seen[$unique])) {
                $local['style_no'] = "Line {$n}: style {$style}".($color !== '' ? " in {$color}" : '').' is already on line '.$seen[$unique].'. Combine them.';
            }
            $style !== '' && $seen[$unique] ??= $n;

            foreach ($local as $field => $message) {
                $errors[$key.$field] = $message;
            }

            if ($local === []) {
                $lines[] = [
                    'row' => $i, 'line_no' => count($lines) + 1, 'style_no' => $style, 'description' => $description, 'color' => $color,
                    'hs_code' => $hs, 'quantity' => $qty, 'unit_price' => $price,
                    'amount_minor' => Money::toMinor($price) * $qty,
                ];
            }
        }

        if ($lines === [] && ! array_filter($errors, fn ($k) => str_starts_with($k, 'lines'), ARRAY_FILTER_USE_KEY)) {
            $errors['lines'] = 'Add at least one invoice line.';
        }

        return $lines;
    }

    /**
     * @param  array<int|string, mixed>  $rows
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, string>  $errors
     * @return list<array<string, mixed>>
     */
    private function cleanPacking(array $rows, array $lines, array &$errors): array
    {
        $known = [];
        foreach ($lines as $line) {
            $known[strtolower($line['style_no'].'|'.$line['color'])] = true;
        }

        $out = [];
        $ranges = [];

        foreach (array_values($rows) as $i => $row) {
            $row = (array) $row;

            if ($this->blank($row)) {
                continue;
            }

            if (count($out) >= self::MAX_PACKING_ROWS) {
                $errors['packing'] = 'A packing list can have at most '.self::MAX_PACKING_ROWS.' rows.';
                break;
            }

            $n = $i + 1;
            $key = "packing.{$i}.";
            $local = [];

            $from = $this->intIn($row['carton_from'] ?? null, 1, 9_999_999);
            $to = $this->intIn($row['carton_to'] ?? null, 1, 9_999_999);
            $from === null && $local['carton_from'] = "Packing row {$n}: enter the first carton number.";
            $to === null && $local['carton_to'] = "Packing row {$n}: enter the last carton number.";

            if ($from !== null && $to !== null && $to < $from) {
                $local['carton_to'] = "Packing row {$n}: the last carton number cannot be below the first.";
            }

            $style = strtoupper((string) ($this->text($row['style_no'] ?? null, 40) ?? ''));
            $color = (string) ($this->text($row['color'] ?? null, 40) ?? '');

            if ($style === '') {
                $local['style_no'] = "Packing row {$n}: enter the style number.";
            } elseif (! isset($known[strtolower($style.'|'.$color)])) {
                $local['style_no'] = "Packing row {$n}: style {$style}".($color !== '' ? " in {$color}" : '').' is not on the invoice lines.';
            }

            $sizes = $this->parseSizes((string) ($row['sizes'] ?? ''), $n, $local);
            $perCarton = $this->intIn($row['pcs_per_carton'] ?? null, 1, 100_000);
            $sum = array_sum($sizes);

            if ($sizes !== [] && $perCarton !== null && $perCarton !== $sum) {
                $local['pcs_per_carton'] = "Packing row {$n}: the sizes add up to {$sum} pcs but pieces per carton says {$perCarton}.";
            } elseif ($sizes !== [] && $perCarton === null && ! isset($local['sizes'])) {
                $perCarton = $sum;
            } elseif ($sizes === [] && $perCarton === null && ! isset($local['sizes'])) {
                $local['pcs_per_carton'] = "Packing row {$n}: enter the pieces per carton, or the size breakdown.";
            }

            $net = $this->kgToGrams($row['net_kg'] ?? null);
            $gross = $this->kgToGrams($row['gross_kg'] ?? null);
            $net === null && $local['net_kg'] = "Packing row {$n}: enter the net weight per carton in kg (up to 3 decimals).";
            $gross === null && $local['gross_kg'] = "Packing row {$n}: enter the gross weight per carton in kg (up to 3 decimals).";

            if ($net !== null && $gross !== null && $gross < $net) {
                $local['gross_kg'] = "Packing row {$n}: the gross weight cannot be below the net weight.";
            }

            $dims = [];
            foreach (['length_cm' => 'length', 'width_cm' => 'width', 'height_cm' => 'height'] as $field => $label) {
                $dims[$field] = $this->intIn($row[$field] ?? null, 1, 999);
                $dims[$field] === null && $local[$field] = "Packing row {$n}: enter the carton {$label} in whole cm (1 to 999).";
            }

            if ($from !== null && $to !== null && $to >= $from) {
                foreach ($ranges as [$rf, $rt, $rn]) {
                    if ($from <= $rt && $to >= $rf) {
                        $local['carton_from'] = "Packing row {$n}: cartons {$from} to {$to} overlap cartons {$rf} to {$rt} of row {$rn}.";
                        break;
                    }
                }
                $ranges[] = [$from, $to, $n];
            }

            foreach ($local as $field => $message) {
                $errors[$key.$field] = $message;
            }

            if ($local === []) {
                $out[] = [
                    'row_no' => count($out) + 1, 'carton_from' => $from, 'carton_to' => $to, 'style_no' => $style, 'color' => $color,
                    'sizes' => $sizes === [] ? null : $sizes, 'pcs_per_carton' => $perCarton, 'net_g_per_carton' => $net, 'gross_g_per_carton' => $gross,
                ] + $dims;
            }
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, mixed>  $header
     * @param  array<string, string>  $errors
     * @return array{subtotal:int, freight:int, insurance:int, total:int}
     */
    private function totals(array $lines, array $header, array &$errors): array
    {
        $subtotal = array_sum(array_column($lines, 'amount_minor'));
        $freight = Money::toMinor($header['freight_amount']);
        $insurance = Money::toMinor($header['insurance_amount']);
        $term = $header['incoterm'] ?? '';

        if (in_array($term, ['FOB', 'FCA'], true) && ($freight > 0 || $insurance > 0)) {
            $errors['freight_amount'] = $term.' prices do not include freight or insurance: leave both at zero, or choose CFR or CIF.';
        } elseif ($term === 'CFR') {
            if ($insurance > 0) {
                $errors['insurance_amount'] = 'CFR does not include insurance: leave it at zero, or choose CIF.';
            }
            if ($freight <= 0 && ! isset($errors['freight_amount'])) {
                $errors['freight_amount'] = 'CFR includes the freight: enter the freight amount.';
            }
        } elseif ($term === 'CIF') {
            if ($freight <= 0 && ! isset($errors['freight_amount'])) {
                $errors['freight_amount'] = 'CIF includes the freight: enter the freight amount.';
            }
            if ($insurance <= 0 && ! isset($errors['insurance_amount'])) {
                $errors['insurance_amount'] = 'CIF includes the insurance: enter the insurance amount.';
            }
        }

        $total = $subtotal + $freight + $insurance;

        if ($total > ExportShipment::MAX_TOTAL_MINOR) {
            $errors['lines'] = 'The invoice total is too large (limit 99,999,999.99).';
        }

        return ['subtotal' => $subtotal, 'freight' => $freight, 'insurance' => $insurance, 'total' => $total];
    }

    /** @param  array<string, int>  $totals @return array<string, string> */
    private function totalsColumns(array $totals): array
    {
        return [
            'subtotal' => Money::fromMinor($totals['subtotal']),
            'freight_amount' => Money::fromMinor($totals['freight']),
            'insurance_amount' => Money::fromMinor($totals['insurance']),
            'total' => Money::fromMinor($totals['total']),
        ];
    }

    /** @param  array{lines: list<array<string, mixed>>, packing: list<array<string, mixed>>}  $clean */
    private function replaceChildren(ExportShipment $shipment, array $clean): void
    {
        $shipment->lines()->delete();
        $shipment->packingRows()->delete();

        foreach ($clean['lines'] as $line) {
            $row = new ExportShipmentLine(['style_no' => $line['style_no'], 'description' => $line['description'], 'color' => $line['color'], 'hs_code' => $line['hs_code'], 'quantity' => $line['quantity'], 'unit_price' => $line['unit_price']]);
            $row->forceFill(['export_shipment_id' => $shipment->id, 'line_no' => $line['line_no'], 'amount' => Money::fromMinor($line['amount_minor'])])->save();
        }

        foreach ($clean['packing'] as $p) {
            $row = new ExportPackingRow(array_diff_key($p, ['row_no' => 1]));
            $row->forceFill(['export_shipment_id' => $shipment->id, 'row_no' => $p['row_no']])->save();
        }

        $shipment->unsetRelation('lines')->unsetRelation('packingRows');
    }

    // --------------------------------------------------------- checks

    /** @return list<string> */
    private function cartonProblems(ExportShipment $shipment): array
    {
        $problems = [];
        $expected = 1;

        foreach ($shipment->packingRows->sortBy('carton_from') as $row) {
            if ($row->carton_from > $expected) {
                $problems[] = 'Carton numbers have a gap: carton '.$expected.($row->carton_from - 1 > $expected ? ' to '.($row->carton_from - 1) : '').' is not in any packing row.';
            }
            $expected = max($expected, $row->carton_to + 1);
        }

        return $problems;
    }

    /** @return list<string> */
    private function quantityProblems(ExportShipment $shipment): array
    {
        $packed = [];
        foreach ($shipment->packingRows as $row) {
            $k = strtolower($row->style_no.'|'.$row->color);
            $packed[$k] = ($packed[$k] ?? 0) + $row->pieces();
        }

        $problems = [];
        foreach ($shipment->lines as $line) {
            $k = strtolower($line->style_no.'|'.$line->color);
            $have = $packed[$k] ?? 0;

            if ($have !== $line->quantity) {
                $problems[] = 'Style '.$line->style_no.($line->color !== '' ? ' ('.$line->color.')' : '').': the invoice says '.number_format($line->quantity).' pcs but the packing list holds '.number_format($have).' pcs.';
            }
            unset($packed[$k]);
        }

        foreach (array_keys($packed) as $k) {
            $problems[] = 'The packing list has pieces for '.$k.' that are not on the invoice.';
        }

        return $problems;
    }

    /** @throws ValidationException */
    private function assertWithinLc(int $totalMinor, ExportLc $lc, ?int $exceptShipmentId): void
    {
        $remaining = $lc->remainingMinor($exceptShipmentId);

        if ($totalMinor > $remaining) {
            throw ValidationException::withMessages(['lines' => 'This invoice ('.Money::fromMinor($totalMinor).' '.$lc->currency.') is more than what is left on the L/C: '.Money::fromMinor($remaining).' '.$lc->currency.' including the '.rtrim(rtrim(number_format((float) $lc->tolerance_percent, 2, '.', ''), '0'), '.').'% tolerance.']);
        }
    }

    private function lockLc(ExportLc $lc): ExportLc
    {
        return $this->lockLcId((int) $lc->getKey());
    }

    /**
     * Locks the L/C row. This must be the FIRST read of the transaction: on MySQL (REPEATABLE READ) a plain
     * SELECT before the lock would fix the snapshot, and the invoiced total read afterwards could miss an
     * invoice issued while we waited for the lock.
     */
    private function lockLcId(int $id): ExportLc
    {
        return ExportLc::query()->whereKey($id)->with('customer')->lockForUpdate()->firstOrFail();
    }

    private function lockShipment(ExportShipment $shipment): ExportShipment
    {
        return ExportShipment::query()->whereKey($shipment->getKey())->lockForUpdate()->firstOrFail();
    }

    /** @throws ValidationException */
    private function assertLcOpen(ExportLc $lc): void
    {
        if (! $lc->isOpen()) {
            throw ValidationException::withMessages(['lines' => 'A '.strtolower($lc->statusLabel()).' L/C cannot take new or changed shipments.']);
        }
    }

    /** @throws ValidationException */
    private function assertDraft(ExportShipment $shipment): void
    {
        if (! $shipment->isDraft()) {
            throw ValidationException::withMessages(['status' => 'Only a draft can be changed. This shipment is '.strtolower($shipment->statusLabel()).'.']);
        }
    }

    // --------------------------------------------------------- parsing

    /** @param  array<string, mixed>  $row */
    private function blank(array $row): bool
    {
        foreach ($row as $value) {
            if (is_scalar($value) && trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }

    private function intIn(mixed $value, int $min, int $max): ?int
    {
        $text = trim((string) ($value ?? ''));

        if (! preg_match('/^\d{1,9}$/', $text)) {
            return null;
        }

        $n = (int) $text;

        return $n >= $min && $n <= $max ? $n : null;
    }

    /** "4.5" => 4500 grams. At most 3 decimals, above zero, below 10,000 kg. */
    private function kgToGrams(mixed $value): ?int
    {
        $text = trim((string) ($value ?? ''));

        if (! preg_match('/^(\d{1,4})(?:\.(\d{1,3}))?$/', $text, $m)) {
            return null;
        }

        $grams = ((int) $m[1]) * 1000 + (int) str_pad($m[2] ?? '', 3, '0');

        return $grams > 0 ? $grams : null;
    }

    /**
     * "S:5, M:10, L:10, XL:5" => ['S' => 5, ...]. Empty text means no breakdown.
     *
     * @param  array<string, string>  $local
     * @return array<string, int>
     */
    private function parseSizes(string $text, int $n, array &$local): array
    {
        $text = trim($text);

        if ($text === '') {
            return [];
        }

        $sizes = [];

        foreach (preg_split('/[,;\n]+/', $text) ?: [] as $part) {
            $part = trim($part);

            if ($part === '') {
                continue;
            }

            if (! preg_match('/^([A-Za-z0-9][A-Za-z0-9.\/\-]{0,9})\s*[:=]\s*(\d{1,5})$/', $part, $m) || (int) $m[2] < 1) {
                $local['sizes'] = "Packing row {$n}: write sizes like S:5, M:10, L:10 (each size once, with a quantity above zero).";

                return [];
            }

            $name = strtoupper($m[1]);

            if (isset($sizes[$name])) {
                $local['sizes'] = "Packing row {$n}: size {$name} appears twice.";

                return [];
            }

            $sizes[$name] = (int) $m[2];
        }

        return $sizes;
    }

    /** @param  array<string, string>  $errors */
    private function reference(mixed $value, string $field, string $label, array &$errors): ?string
    {
        $text = strtoupper(trim(preg_replace('/\s+/', ' ', (string) ($value ?? '')) ?? ''));

        if ($text === '') {
            return null;
        }

        if (strlen($text) > 40 || ! preg_match('#^[A-Z0-9][A-Z0-9 /.\-]*$#', $text)) {
            $errors[$field] = "The {$label} has letters, digits, space and / . - only (up to 40 characters).";

            return null;
        }

        return $text;
    }
}
