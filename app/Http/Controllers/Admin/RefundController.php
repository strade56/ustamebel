<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Refund;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Xaridorga qaytarishlar: qo‘lda ko‘rish kerak bo‘lganlar (failed) yuqorida, kutilayotganlar, keyin bajarilganlar. */
class RefundController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/Refunds', [
            'rows' => Refund::with('order.buyer', 'payment')
                ->orderByRaw("case status when 'failed' then 0 when 'pending' then 1 else 2 end")->orderByDesc('id')->limit(100)->get()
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
                ]),
        ]);
    }

    /** Qo‘lda qayta urinish: failed → pending, urinishlar noldan (refunds:process keyingi soatda oladi). */
    public function retry(Request $request, Refund $refund): RedirectResponse
    {
        if ($refund->status === 'failed' && $refund->payment_id !== null) {
            $refund->update(['status' => 'pending', 'attempts' => 0, 'error' => null]);
            AuditLog::record('refund.retried', $refund, ['actor_id' => $request->user()->id]);
        }

        return back();
    }
}
