<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExportShipment;
use App\Services\DocumentService;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** Printable commercial documents. Drafts print with a DRAFT mark and no invoice number; cancelled shipments print nothing. */
class ShipmentDocumentController extends Controller
{
    public function show(ExportShipment $shipment, string $doc, DocumentService $documents): View
    {
        $view = $this->resolve($shipment, $doc);

        return view($view, $documents->shipmentDocument($shipment));
    }

    public function pdf(ExportShipment $shipment, string $doc, DocumentService $documents): Response
    {
        $view = $this->resolve($shipment, $doc);
        $name = $doc.'-'.($shipment->invoice_number ?? $shipment->shipment_number);

        return $documents->pdfResponse($documents->pdf($view, $documents->shipmentDocument($shipment, true)), $name);
    }

    private function resolve(ExportShipment $shipment, string $doc): string
    {
        $this->authorize('view', $shipment);

        abort_unless(array_key_exists($doc, ExportShipment::DOCUMENTS), 404);
        abort_if($shipment->isCancelled(), 404);

        return 'documents.export-'.$doc;
    }
}
