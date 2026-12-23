<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AccountsService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Throwable;

class AccountsController extends Controller
{
    public function index(Request $request, AccountsService $accounts): View
    {
        $this->authorize('view-accounts');

        $from = $this->date($request->query('from'), now()->startOfMonth());
        $to = $this->date($request->query('to'), now());

        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        return view('admin.accounts.index', [
            'summary' => $accounts->summary($from, $to),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
        ]);
    }

    private function date(mixed $value, Carbon $default): Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return $default->copy()->startOfDay();
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $value)->startOfDay();
        } catch (Throwable) {
            return $default->copy()->startOfDay();
        }
    }
}
