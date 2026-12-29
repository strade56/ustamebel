<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Payouts\PayoutService;
use App\Domain\Sellers\SellerNotifier;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Payout;
use App\Support\Money;
use App\Support\StaffSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Ustalarga yechishlar: natijasi noma‘lum (pending) yuqorida, admin provayder kabinetida tekshirib yopadi (ARCH-02). */
class PayoutController extends Controller
{
    public function index(Request $request): Response
    {
        $admin = $request->user()->hasRole('admin');

        $s = new StaffSearch($request);
        $page = Payout::with('seller')
            ->when($s->q !== '', fn ($b) => $b->whereHas('seller', fn ($w) => $w->whereLike('brand_name', $s->like)->orWhereHas('user', $s->user(...))))
            ->orderByRaw("case status when 'pending' then 0 else 1 end")->orderByDesc('id')->simplePaginate(30)->withQueryString();

        return Inertia::render('Admin/Payouts', [
            'rows' => collect($page->items())
                ->map(fn (Payout $p) => [
                    'id' => $p->id,
                    'seller' => $p->seller->brand_name,
                    'amount' => (int) $p->amount_tiyin,
                    'card' => $p->card_last4,
                    'source' => $p->source,
                    'status' => $p->status,
                    'error' => $p->error,
                    'date' => $p->created_at?->format('d.m.Y H:i'),
                    'decide' => $admin && $p->isStuck(),
                ]),
            'q' => $s->q,
            'prev' => $page->previousPageUrl(),
            'next' => $page->nextPageUrl(),
        ]);
    }

    public function decide(Request $request, Payout $payout, PayoutService $payouts, SellerNotifier $notifier): RedirectResponse
    {
        $data = $request->validate(['result' => ['required', 'in:paid,failed'], 'note' => ['required', 'string', 'min:5', 'max:200']]);
        abort_unless($payout->isStuck() || $payout->status !== 'pending', 409); // provayder so‘rovi hali ketayotgan bo‘lishi mumkin
        $done = DB::transaction(function () use ($request, $payout, $payouts, $data) {
            $done = $data['result'] === 'paid'
                ? $payouts->settle($payout, 'manual:'.$request->user()->id)
                : $payouts->revert($payout, $data['note']);
            if ($done) {
                AuditLog::record('payout.manual', $payout, ['actor_id' => $request->user()->id, 'meta' => [...$data, 'amount' => (int) $payout->amount_tiyin]]);
            }

            return $done;
        });
        if (! $done) {
            return back()->with('error', __('admin.payouts.already'));
        }
        $seller = $payout->seller()->with('user')->firstOrFail();
        $notifier->notify($seller, 'payout_'.$data['result'], ['amount' => Money::format((int) $payout->amount_tiyin, $seller->user->locale)]);

        return back()->with('status', __('admin.payouts.done'));
    }
}
