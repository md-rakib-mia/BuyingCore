<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GatewayPayment;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Read-only list of online payment attempts. "Needs review" rows are money taken but not applied. */
class OnlinePaymentController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()?->hasPermission('payments'), 403);

        $rows = GatewayPayment::query()->with(['invoice:id,invoice_number', 'user:id,name'])
            ->when(array_key_exists((string) $request->query('status'), GatewayPayment::LABELS), fn ($q) => $q->where('status', $request->query('status')))
            ->latest('id')->paginate(25)->withQueryString();

        return view('admin.online-payments.index', [
            'rows' => $rows,
            'reviewCount' => GatewayPayment::query()->where('status', GatewayPayment::REVIEW)->count(),
        ]);
    }
}
