<?php

namespace App\Http\Controllers;

use App\Domain\Orders\OrderNotifier;
use App\Domain\Orders\OrderStateMachine;
use App\Models\MeasurementReport;
use App\Models\Message;
use App\Models\Order;
use App\Support\Money;
use Dompdf\Dompdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Buyurtma chati: xaridor ↔ usta. Real vaqt o‘rniga qisqa so‘rov (polling) — shortcut: Reverb o‘rnatilganda broadcast qo‘shiladi. */
class ChatController extends Controller
{
    public const PAGE = 200;

    public function show(Request $request, Order $order): Response
    {
        $role = $this->role($request, $order);
        $order->load('seller.district', 'request.furnitureType', 'buyer');
        $mine = $role === 'buyer';
        $peer = $mine ? $order->seller : null;

        return Inertia::render('Orders/Chat', [
            'order' => ['id' => $order->id, 'number' => $order->number, 'status' => $order->status, 'type' => $order->request->furnitureType->localizedName()],
            'role' => $role,
            'peer' => [
                'name' => $mine ? $order->seller->brand_name : (string) $order->buyer->name,
                'initials' => $mine ? $order->seller->initials() : $order->buyer->initials(),
                'color' => $mine ? $order->seller->avatar_color : null,
            ],
            'estimate' => $this->estimate($order),
            'messages' => $messages = $this->messages($order, $request->user()->id),
            'more' => count($messages) === self::PAGE,
            'back' => $mine ? route('orders.show', $order) : route('seller.orders', ['buyurtma' => $order->id]),
        ]);
    }

    /** Yangi xabarlar (?after=id) — o‘qilgan deb belgilanadi; ?before=id — undan oldingilari. */
    public function poll(Request $request, Order $order): JsonResponse
    {
        $this->role($request, $order);

        return response()->json(['messages' => $this->messages($order, $request->user()->id, $request->integer('after'), $request->integer('before'))]);
    }

    public function store(Request $request, Order $order, OrderNotifier $notifier): JsonResponse
    {
        $this->role($request, $order);
        abort_if(in_array($order->status, ['cancelled'], true), 403);
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:2000', 'required_without:photo'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,heic', 'max:8192'],
            'caption' => ['nullable', 'string', 'max:60'],
        ]);
        $user = $request->user();
        $recipient = $user->id === $order->buyer_id ? $order->seller->user : $order->buyer;
        // Qabul qiluvchida mening o‘qilmagan xabarim bo‘lmasa — bildirishnoma (spam bo‘lmasin)
        $fresh = ! Message::where('order_id', $order->id)->where('user_id', $user->id)->whereNull('read_at')->exists();

        $m = Message::create(['order_id' => $order->id, 'user_id' => $user->id, 'body' => $data['body'] ?? null, 'caption' => $data['caption'] ?? null]);
        if ($request->hasFile('photo')) {
            $m->addMediaFromRequest('photo')->toMediaCollection('photo');
        }
        if ($fresh) {
            $notifier->send($recipient, $order, 'chat', ['name' => $user->name]);
        }

        return response()->json(['message' => $this->present($m->fresh('media'), $user->id)], 201);
    }

    /** Smeta PDF — buyurtma ishtirokchilariga. */
    public function estimatePdf(Request $request, Order $order): HttpResponse
    {
        $this->role($request, $order);
        $est = $this->estimate($order);
        abort_if($est === null, 404);
        $order->load('seller', 'request.furnitureType', 'request.district', 'request.estimate', 'offer', 'stages');
        $p = $order->request->estimate?->params;
        $m = MeasurementReport::firstWhere('order_id', $order->id);
        $html = view('pdf.estimate', [
            'order' => $order,
            // O‘lchovchi dalolatnomasi aniq; u bo‘lmasa kalkulyator o‘lchami
            'dims' => match (true) {
                $m !== null => "{$m->width_mm} × {$m->height_mm} × {$m->depth_mm} mm",
                $p !== null => "{$p['w']} × {$p['h']} × {$p['d']} mm",
                default => null,
            },
            'total' => Money::format($order->total_tiyin, 'uz'),
            'stages' => $order->stages->filter(fn ($s) => $s->amount_tiyin > 0)->map(fn ($s) => [__('order.stage.'.$s->code, [], 'uz'), Money::format($s->amount_tiyin, 'uz')]),
        ])->render();
        $pdf = new Dompdf(['defaultFont' => 'DejaVu Sans']);
        $pdf->loadHtml($html);
        $pdf->render();

        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="Smeta_'.$order->number.'.pdf"']);
    }

    private function role(Request $request, Order $order): string
    {
        $roles = app(OrderStateMachine::class)->roles($order, $request->user());
        $role = in_array('buyer', $roles, true) ? 'buyer' : (in_array('seller', $roles, true) ? 'seller' : null);
        abort_if($role === null, 404);

        return $role;
    }

    /**
     * Smeta kartasi: usta smetani yuborgandan keyin ko‘rinadi.
     *
     * @return array{name: string, total: int, url: string, pending: bool, orderUrl: string}|null
     */
    private function estimate(Order $order): ?array
    {
        if (! in_array($order->status, ['estimate_approval', 'production', 'installation', 'acceptance', 'closed', 'disputed'], true)
            || ! ($order->stage('estimate')->submitted_at || $order->stage('estimate')->confirmed_at)) {
            return null;
        }

        return [
            'name' => 'Smeta_'.$order->number.'.pdf',
            'total' => $order->total_tiyin,
            'url' => route('orders.estimate.pdf', $order),
            'pending' => $order->status === 'estimate_approval',
            'orderUrl' => route('orders.show', $order),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function messages(Order $order, int $viewerId, int $after = 0, int $before = 0): array
    {
        $unread = Message::where('order_id', $order->id)->where('user_id', '!=', $viewerId)->whereNull('read_at');
        if ((clone $unread)->exists()) { // har 5 soniyada behuda yozmaymiz
            $unread->update(['read_at' => now()]);
        }

        // Ochilganda va orqaga varaqlaganda oxirgilari, kuzatuvda (after) ketma-ket keyingilari
        return Message::with('media')->where('order_id', $order->id)->where('id', '>', $after)
            ->when($before, fn ($q) => $q->where('id', '<', $before))
            ->orderBy('id', $after ? 'asc' : 'desc')->limit(self::PAGE)->get()->sortBy('id')->values()
            ->map(fn (Message $m) => $this->present($m, $viewerId))->all();
    }

    /** @return array<string, mixed> */
    private function present(Message $m, int $viewerId): array
    {
        $at = $m->created_at->copy()->setTimezone(config('app.timezone'));
        $media = $m->getFirstMedia('photo');

        return [
            'id' => $m->id,
            'mine' => $m->user_id === $viewerId,
            'text' => $m->body,
            'caption' => $m->caption,
            'photo' => $media ? route('orders.file', [$m->order_id, $media]) : null,
            'day' => $at->toDateString(),
            'time' => $at->format('H:i'),
            'read' => $m->read_at !== null,
        ];
    }
}
