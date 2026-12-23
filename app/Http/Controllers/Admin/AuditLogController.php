<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Read-only viewer. Entries are append-only and sanitized when written (see AuditLogger). */
class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('view-audit-log');

        $data = $request->validate([
            'user_id' => ['nullable', 'integer'],
            'action' => ['nullable', 'string', 'max:60'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $logs = ActivityLog::query()->with('user:id,name,role')
            ->when($data['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->when($data['action'] ?? null, fn ($q, $a) => $q->where('action', 'like', str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $a).'%'))
            ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($data['to'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
            ->latest('id')->paginate(30)->withQueryString();

        return view('admin.audit.index', [
            'logs' => $logs,
            'filters' => $data,
            'users' => User::query()->privileged()->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
