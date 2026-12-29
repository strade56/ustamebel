<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Orders\DisputeService;
use App\Domain\Orders\OrderTransitionException;
use App\Http\Controllers\Controller;
use App\Http\Presenters\AdminDisputes;
use App\Models\Dispute;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DisputeController extends Controller
{
    public function index(Request $request, AdminDisputes $page): Response
    {
        return Inertia::render('Admin/Disputes', $page->build($request->integer('nizo') ?: null, $request->user()));
    }

    public function resolve(Request $request, Dispute $dispute, DisputeService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:full_refund,partial,release,rejected'],
            'buyer_som' => ['required_if:decision,partial', 'nullable', 'integer', 'min:1'],
            'justification' => ['required', 'string', 'min:10', 'max:2000'],
        ]);
        try {
            $done = $service->resolve($dispute, $request->user(), $data['decision'], isset($data['buyer_som']) ? (int) $data['buyer_som'] * 100 : null, $data['justification']);
        } catch (OrderTransitionException $e) {
            return back()->withErrors(['decision' => __($e->key)]);
        }

        if (! $done) {
            return to_route('admin.disputes', ['nizo' => $dispute->id])->with('status', __('dispute.admin.proposed', ['number' => $dispute->number]));
        }

        return to_route('admin.disputes')->with('status', __('dispute.admin.resolved', ['number' => $dispute->number]));
    }

    public function extend(Request $request, Dispute $dispute, DisputeService $service): RedirectResponse
    {
        try {
            $service->extend($dispute, $request->user());
        } catch (OrderTransitionException $e) {
            return back()->withErrors(['decision' => __($e->key)]);
        }

        return back()->with('status', __('dispute.admin.extended'));
    }
}
