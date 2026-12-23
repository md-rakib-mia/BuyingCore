<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReportFilterRequest;
use App\Models\Order;
use App\Services\DocumentService;
use App\Services\ReportService;
use App\Support\Csv;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(): View
    {
        $this->authorize('view-reports');

        return view('admin.reports.index', ['types' => ReportService::TYPES, 'statuses' => Order::LABELS]);
    }

    public function show(ReportFilterRequest $request, string $type, ReportService $reports, DocumentService $documents): View|Response|StreamedResponse
    {
        abort_unless(array_key_exists($type, ReportService::TYPES), 404);

        $filters = $request->validated();
        $format = $filters['format'] ?? 'html';
        $report = $reports->build($type, $filters);

        if ($format === 'csv') {
            return Csv::stream($type.'-report-'.now()->format('Ymd-His'), $report['columns'], $report['rows']);
        }

        [$rows, $truncated] = $this->take($report['rows'], ReportService::DISPLAY_LIMIT);
        $meta = $reports->describeFilters($filters);

        if ($format === 'pdf') {
            $data = $documents->report($report['title'], $report['columns'], $rows, $meta, true);

            return $documents->pdfResponse($documents->pdf('documents.report', $data, 'a4', count($report['columns']) > 6 ? 'landscape' : 'portrait'), $type.'-report');
        }

        return view('admin.reports.show', [
            'type' => $type,
            'title' => $report['title'],
            'columns' => $report['columns'],
            'rows' => $rows,
            'truncated' => $truncated,
            'filters' => $filters,
            'meta' => $meta,
        ]);
    }

    /** @return array{0: array<int, array<int, mixed>>, 1: bool} */
    private function take(iterable $rows, int $limit): array
    {
        $out = [];

        foreach ($rows as $row) {
            if (count($out) === $limit) {
                return [$out, true];
            }

            $out[] = $row;
        }

        return [$out, false];
    }
}
