<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Orders\MeasurementService;
use App\Domain\Orders\MeasurerAssigner;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\OrderTransitionException;
use App\Http\Controllers\Controller;
use App\Http\Presenters\OrderPage;
use App\Models\AuditLog;
use App\Models\Dispute;
use App\Models\Message;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Support\Dates;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/** Buyurtmalar ro‘yxati va kartasi (FUNC-19); xodim amali — o‘lchovchini almashtirish va qayta o‘lchash (FUNC-13). */
class OrderController extends Controller
{
    private const STATUSES = [...OrderStateMachine::FLOW, 'disputed', 'cancelled'];

    public function index(Request $request): Response
    {
        $q = trim((string) $request->string('q')->limit(60, ''));
        $status = in_array($request->query('holat'), self::STATUSES, true) ? (string) $request->query('holat') : null;
        $like = '%'.addcslashes($q, '%_\\').'%';
        $digits = preg_replace('/\D/', '', $q);

        $page = Order::with('buyer', 'seller', 'request.furnitureType')
            ->when($status, fn ($b) => $b->where('status', $status))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w
                ->whereLike('number', $like)
                ->orWhereHas('buyer', fn ($u) => $u->whereLike('name', $like)->when(strlen($digits) >= 4, fn ($p) => $p->orWhereLike('phone', "%$digits%")))
                ->orWhereHas('seller', fn ($s) => $s->whereLike('brand_name', $like))))
            ->latest('id')->simplePaginate(30)->withQueryString();

        return Inertia::render('Admin/Orders', [
            'q' => $q,
            'status' => $status,
            'statuses' => self::STATUSES,
            'rows' => collect($page->items())->map(fn (Order $o) => [
                'id' => $o->id,
                'number' => $o->number,
                'type' => $o->request->furnitureType->localizedName(),
                'buyer' => $o->buyer->name ?? Phone::format($o->buyer->phone),
                'seller' => $o->seller->brand_name,
                'status' => $o->status,
                'total' => $o->total_tiyin,
                'late' => $o->is_late,
                'date' => Dates::day($o->created_at),
            ]),
            'prev' => $page->previousPageUrl(),
            'next' => $page->nextPageUrl(),
        ]);
    }

    public function show(Request $request, Order $order, OrderPage $page, MeasurerAssigner $assigner): Response
    {
        // Yozishma faqat so‘ralganda ochiladi va kim ochgani jurnalga yoziladi
        $chat = $request->boolean('chat');
        if ($chat) {
            AuditLog::record('order.chat_viewed', $order);
        }

        $load = $order->status === 'measuring' ? $assigner->load($order->request->preferred_date) : null;

        return Inertia::render('Admin/Order', [
            'measurerId' => $order->measurer_id,
            'measureDate' => Dates::day($order->request->preferred_date),
            'measurers' => $load ? User::role('measurer')->orderBy('name')->get()->map(fn (User $u) => ['value' => $u->id, 'label' => __('admin.order.measurer_load', ['name' => $u->name ?? $u->phone, 'n' => $load[$u->id] ?? 0])]) : [],
            'canRemeasure' => app(OrderStateMachine::class)->can($order, 'measuring', $request->user()) && $order->status === 'estimate_approval',
            'order' => $page->build($order, $request->user()),
            'buyer' => ['id' => $order->buyer_id, 'name' => $order->buyer->name ?? __('admin.order.buyer'), 'phone' => Phone::format($order->buyer->phone)],
            'sellerUserId' => $order->seller->user_id,
            'payments' => $order->payments()->latest('id')->get()->map(fn (Payment $p) => [
                'id' => $p->id, 'provider' => $p->provider, 'status' => $p->status, 'amount' => $p->amount_tiyin, 'stages' => $p->stage_codes,
                'date' => Dates::moment($p->paid_at ?? $p->created_at), 'error' => $p->error_note,
            ]),
            'refunds' => Refund::where('order_id', $order->id)->latest('id')->get()->map(fn (Refund $r) => [
                'id' => $r->id, 'status' => $r->status, 'amount' => $r->amount_tiyin, 'date' => Dates::moment($r->refunded_at ?? $r->created_at), 'error' => $r->error,
            ]),
            'disputes' => $order->disputes()->latest('id')->get()->map(fn (Dispute $d) => [
                'id' => $d->id, 'number' => $d->number, 'open' => $d->status !== 'resolved', 'date' => Dates::moment($d->created_at), 'text' => $d->justification ?? $d->description,
            ]),
            'chatCount' => Message::where('order_id', $order->id)->count(),
            'chat' => $chat ? Message::with('media')->where('order_id', $order->id)->latest('id')->limit(200)->get()->reverse()->values()->map(fn (Message $m) => [
                'id' => $m->id,
                'name' => $m->user_id === $order->buyer_id ? ($order->buyer->name ?? __('admin.order.buyer')) : $order->seller->brand_name,
                'at' => Dates::moment($m->created_at),
                'text' => $m->body ?? $m->caption,
                'photo' => ($media = $m->getFirstMedia('photo')) ? route('orders.file', [$order->id, $media]) : null,
            ]) : null,
        ]);
    }

    public function measurer(Request $request, Order $order, MeasurerAssigner $assigner): RedirectResponse
    {
        $id = $request->validate(['measurer_id' => ['required', 'integer', 'exists:users,id']])['measurer_id'];

        return $this->act(fn () => $assigner->reassign($order, User::findOrFail($id), $request->user()), 'admin.order.measurer_done');
    }

    public function remeasure(Request $request, Order $order, MeasurementService $service): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before:+60 days'],
            'reason' => ['required', 'string', 'min:5', 'max:300'],
        ]);

        return $this->act(fn () => $service->remeasure($order, $request->user(), Carbon::parse($data['date']), $data['reason']), 'admin.order.remeasure_done');
    }

    private function act(callable $fn, string $done): RedirectResponse
    {
        try {
            $fn();
        } catch (OrderTransitionException $e) {
            return back()->withErrors(['order' => __($e->key)]);
        }

        return back()->with('status', __($done));
    }
}
