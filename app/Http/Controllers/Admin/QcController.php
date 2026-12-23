<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AqlInspectionRequest;
use App\Http\Requests\Admin\QcInspectionRequest;
use App\Services\DocumentService;
use Illuminate\Http\Response;
use App\Models\Order;
use App\Models\QcInspection;
use App\Services\QcService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class QcController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', QcInspection::class);

        $inspections = QcInspection::query()
            ->with(['order', 'inspector', 'orderItem'])
            ->when(in_array($request->query('result'), array_keys(QcInspection::RESULT_LABELS), true), fn ($q) => $q->where('result', $request->query('result')))
            ->when($request->query('order'), fn ($q, $id) => $q->where('order_id', (int) $id))
            ->latest('inspected_on')->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.qc.index', ['inspections' => $inspections]);
    }

    /** Step 1 (no ?order): pick an order. Step 2 (?order=ID): fill in the inspection. */
    public function create(Request $request): View
    {
        $this->authorize('create', QcInspection::class);

        $order = $request->integer('order') > 0
            ? Order::query()->with('items')->where('status', '!=', Order::STATUS_CANCELLED)->find($request->integer('order'))
            : null;

        return view('admin.qc.form', [
            'order' => $order,
            'orders' => $order === null
                ? Order::query()->where('status', '!=', Order::STATUS_CANCELLED)->latest('id')->limit(200)->get(['id', 'order_number', 'status'])
                : collect(),
        ]);
    }

    public function store(QcInspectionRequest $request, QcService $qc): RedirectResponse
    {
        $orderId = $request->integer('order');
        $order = Order::query()->findOrFail($orderId);

        $inspection = $qc->record($order, $request->validated(), $request->user());

        return redirect()->route('admin.qc.show', $inspection)->with('success', 'Inspection recorded.');
    }

    /** Same two steps as the manual form, but the sample size and verdict are calculated from the AQL plan. */
    public function createAql(Request $request): View
    {
        $this->authorize('create', QcInspection::class);

        $order = $request->integer('order') > 0
            ? Order::query()->with('items')->where('status', '!=', Order::STATUS_CANCELLED)->find($request->integer('order'))
            : null;

        return view('admin.qc.aql-form', [
            'order' => $order,
            'orders' => $order === null
                ? Order::query()->where('status', '!=', Order::STATUS_CANCELLED)->latest('id')->limit(200)->get(['id', 'order_number', 'status'])
                : collect(),
        ]);
    }

    public function storeAql(AqlInspectionRequest $request, QcService $qc): RedirectResponse
    {
        $order = Order::query()->findOrFail($request->integer('order'));

        $inspection = $qc->recordAql($order, $request->validated(), $request->user());

        return redirect()->route('admin.qc.show', $inspection)
            ->with('success', 'AQL inspection recorded: '.$inspection->resultLabel().'.');
    }

    public function report(QcInspection $inspection, DocumentService $documents): View
    {
        $this->authorize('view', $inspection);

        return view('documents.qc-report', $documents->qcReport($inspection));
    }

    public function reportPdf(QcInspection $inspection, DocumentService $documents): Response
    {
        $this->authorize('view', $inspection);

        return $documents->pdfResponse(
            $documents->pdf('documents.qc-report', $documents->qcReport($inspection, true)),
            'qc-report-'.$inspection->id
        );
    }

    public function show(QcInspection $inspection): View
    {
        $this->authorize('view', $inspection);

        $inspection->load(['order', 'orderItem', 'inspector', 'defects']);

        return view('admin.qc.show', ['inspection' => $inspection]);
    }
}
