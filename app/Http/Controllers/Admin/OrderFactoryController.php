<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AssignOrderFactoryRequest;
use App\Models\Order;
use App\Services\FactoryAssignmentService;
use Illuminate\Http\RedirectResponse;

class OrderFactoryController extends Controller
{
    public function update(
        AssignOrderFactoryRequest $request,
        Order $order,
        FactoryAssignmentService $assignment
    ): RedirectResponse {
        $updated = $assignment->assign($order, $request->factoryId(), $request->user());
        $warnings = $assignment->warnings($updated);

        $redirect = back()->with('success', 'Factory updated.');

        return $warnings === []
            ? $redirect
            : $redirect->with('warning', 'Assigned, but check: '.implode(' ', $warnings));
    }
}