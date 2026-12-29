<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Reviews\ReviewService;
use App\Domain\Users\UserNotifier;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\SellerReport;
use App\Support\StaffSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Ustalarga shikoyatlar navbati. Jazo (to‘xtatish) usta kartasida: admin.users.show. */
class ReportController extends Controller
{
    public function __construct(private UserNotifier $notifier) {}

    public function index(Request $request): Response
    {
        $s = new StaffSearch($request);
        $page = SellerReport::with('seller', 'reporter', 'review')
            ->when($s->q !== '', fn ($b) => $b->where(fn ($w) => $w->whereHas('seller', fn ($b) => $b->whereLike('brand_name', $s->like))->orWhereHas('reporter', $s->user(...))))
            ->orderByRaw("status = 'open' desc")->latest('id')->simplePaginate(30)->withQueryString();

        return Inertia::render('Admin/Reports', [
            'rows' => collect($page->items())
                ->map(fn (SellerReport $r) => [
                    'id' => $r->id,
                    'seller' => ['id' => $r->seller_id, 'name' => $r->seller->brand_name, 'user' => $r->seller->user_id],
                    'reporter' => $r->reporter->name,
                    'reason' => $r->reason,
                    'note' => $r->note,
                    'review' => $r->review ? ['id' => $r->review->id, 'rating' => $r->review->rating, 'body' => $r->review->body, 'photos' => $r->review->getMedia('photos')->count(), 'hidden' => $r->review->hidden_at !== null] : null,
                    'date' => $r->created_at?->format('d.m.Y H:i'),
                    'open' => $r->status === 'open',
                ]),
            'q' => $s->q,
            'prev' => $page->previousPageUrl(),
            'next' => $page->nextPageUrl(),
        ]);
    }

    /** Shikoyat qilingan sharhni yashirish yoki qaytarish (FUNC-17). */
    public function toggleReview(SellerReport $report, ReviewService $reviews): RedirectResponse
    {
        abort_unless($report->review !== null, 404);
        $reviews->setHidden($report->review, $report->review->hidden_at === null);

        return back();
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
