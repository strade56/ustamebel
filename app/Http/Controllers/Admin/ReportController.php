<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Users\UserNotifier;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\SellerReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Ustalarga shikoyatlar navbati. Jazo (to‘xtatish) usta kartasida: admin.users.show. */
class ReportController extends Controller
{
    public function __construct(private UserNotifier $notifier) {}

    public function index(): Response
    {
        return Inertia::render('Admin/Reports', [
            'rows' => SellerReport::with('seller', 'reporter')->orderByRaw("status = 'open' desc")->latest('id')->limit(100)->get()
                ->map(fn (SellerReport $r) => [
                    'id' => $r->id,
                    'seller' => ['id' => $r->seller_id, 'name' => $r->seller->brand_name, 'user' => $r->seller->user_id],
                    'reporter' => $r->reporter->name,
                    'reason' => $r->reason,
                    'note' => $r->note,
                    'date' => $r->created_at?->format('d.m.Y H:i'),
                    'open' => $r->status === 'open',
                ]),
        ]);
    }

    public function review(Request $request, SellerReport $report): RedirectResponse
    {
        if ($report->status === 'open') {
            $report->update(['status' => 'reviewed', 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
            AuditLog::record('report.reviewed', $report);
            $this->notifier->notify($report->reporter, 'report_reviewed', ['seller' => $report->seller->brand_name]);
        }

        return back();
    }
}
