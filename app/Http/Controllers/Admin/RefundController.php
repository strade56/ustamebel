<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Refunds\RefundService;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Refund;
use App\Support\StaffSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Xaridorga qaytarishlar: qo‘lda ko‘rish kerak bo‘lganlar (failed) yuqorida, kutilayotganlar, keyin bajarilganlar. */
class RefundController extends Controller
{
    public function index(Request $request): Response
    {
        $s = new StaffSearch($request);
        $page = Refund::with('order.buyer', 'payment')
            ->when($s->q !== '', fn ($b) => $b->whereHas('order', fn ($o) => $o->whereLike('number', $s->like)->orWhereHas('buyer', $s->user(...))))
            ->orderByRaw("case status when 'failed' then 0 when 'pending' then 1 else 2 end")->orderByDesc('id')->simplePaginate(30)->withQueryString();

        return Inertia::render('Admin/Refunds', [
            'rows' => collect($page->items())
                ->map(fn (Refund $r) => [
                    'id' => $r->id,
                    'order' => $r->order->number ?? '#'.$r->order_id,
                    'buyer' => $r->order->buyer->name,
                    'amount' => $r->amount_tiyin,
                    'provider' => $r->payment?->provider,
                    'status' => $r->status,
                    'attempts' => $r->attempts,
                    'error' => $r->error,
                    'date' => $r->created_at?->format('d.m.Y H:i'),
                    'retry' => $r->status === 'failed' && $r->payment_id !== null,
                    'unknown' => $this->unknown($r),
                    'manual' => $r->staffNeeded() && $request->user()->hasRole('admin'),
                ]),
            'q' => $s->q,
            'prev' => $page->previousPageUrl(),
            'next' => $page->nextPageUrl(),
        ]);
    }

    /** Moderator pulni boshqa yo‘l bilan (bank o‘tkazmasi, kabinet) qaytarganini tasdiqlaydi: ledger yopiladi, izoh audit_log'da. */
    public function manual(Request $request, Refund $refund, RefundService $refunds): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:5', 'max:300']]);
        DB::transaction(function () use ($request, $refund, $refunds, $data) {
            $refund = Refund::whereKey($refund->id)->lockForUpdate()->firstOrFail();
            if (! $refund->staffNeeded()) {
                return;
            }
            $refunds->settle($refund->load('payment', 'order.buyer'), 'manual:'.$request->user()->id);
            AuditLog::record('refund.manual', $refund, ['actor_id' => $request->user()->id, 'meta' => ['note' => $data['note'], 'amount' => $refund->amount_tiyin]]);
        });

        return back()->with('status', __('admin.refunds.manual_done'));
    }

    /** Qo‘lda qayta urinish: failed → pending, urinishlar noldan (refunds:process keyingi soatda oladi). */
    public function retry(Request $request, Refund $refund): RedirectResponse
    {
        if ($refund->status === 'failed' && $refund->payment_id !== null) {
            // Natija noma‘lum: pul allaqachon ketgan bo‘lishi mumkin — aniq tasdiqsiz qayta yuborilmaydi (ikki marta qaytarish xavfi)
            if ($this->unknown($refund)) {
                $request->validate(['confirm' => ['accepted']]);
            }
            $refund->forceFill(['status' => 'pending', 'attempts' => 0, 'error' => null])->save();
            AuditLog::record('refund.retried', $refund, ['actor_id' => $request->user()->id]);
        }

        return back();
    }

    private function unknown(Refund $r): bool
    {
        return str_starts_with((string) $r->error, 'Natija noma‘lum');
    }
}
