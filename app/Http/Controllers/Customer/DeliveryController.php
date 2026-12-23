<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Delivery;
use App\Services\DocumentService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DeliveryController extends Controller
{
    public function challan(Request $request, string $challanNumber, DocumentService $documents): Response
    {
        $delivery = Delivery::query()->forCustomer($request->user())->where('challan_number', $challanNumber)->firstOrFail();
        $this->authorize('view', $delivery);

        return $documents->pdfResponse($documents->pdf('documents.challan', $documents->challan($delivery, true)), 'challan-'.$delivery->challan_number);
    }
}
