<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Seller;
use App\Models\SellerReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MasterReportController extends Controller
{
    public function __invoke(Request $request, Seller $seller): RedirectResponse
    {
        abort_unless($seller->isVerified(), 404);
        $user = $request->user();
        if ($seller->user_id === $user->id) {
            throw ValidationException::withMessages(['reason' => __('report.own')]);
        }
        $data = $request->validate([
            'reason' => ['required', Rule::in(SellerReport::REASONS)],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        if (SellerReport::where('seller_id', $seller->id)->where('reporter_id', $user->id)->where('status', 'open')->exists()) {
            throw ValidationException::withMessages(['reason' => __('report.already')]);
        }

        $report = SellerReport::create([...$data, 'seller_id' => $seller->id, 'reporter_id' => $user->id]);
        AuditLog::record('report.created', $report, ['meta' => ['seller' => $seller->id, 'reason' => $data['reason']]]);

        return back()->with('status', __('report.sent'));
    }
}
