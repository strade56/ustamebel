<?php

namespace App\Http\Presenters;

use App\Domain\Orders\DisputeService;
use App\Models\AuditLog;
use App\Models\Dispute;
use App\Models\DisputeEvent;
use App\Models\Message;
use App\Models\User;
use App\Support\Dates;

/** Admin-nizolar: ochiq nizolar (muddat bo‘yicha) va tanlangani. */
class AdminDisputes
{
    public function __construct(private DisputeService $disputes) {}

    /** @return array<string, mixed> */
    public function build(?int $selected, User $viewer): array
    {
        $open = Dispute::with('order.seller.user', 'order.buyer', 'order.request.furnitureType', 'order.stages', 'stage')->where('status', '!=', 'resolved')->get()
            ->sortBy([fn (Dispute $a, Dispute $b) => [$a->appeal_until, $a->deadline_at] <=> [$b->appeal_until, $b->deadline_at]])->values(); // qarori e’lon qilinganlari oxirida
        $current = $open->firstWhere('id', $selected) ?? $open->first();

        return [
            'rows' => $open->map(fn (Dispute $d) => [
                'id' => $d->id,
                'number' => $d->number,
                'status' => $d->status,
                'hours' => (int) max(0, floor(now()->diffInMinutes($d->deadline_at, false) / 60)),
                'late' => $d->deadline_at->isPast(),
                'order' => $d->order->number,
                'type' => $d->order->request->furnitureType->localizedName(),
                'seller' => $d->order->seller->brand_name,
                'frozen' => $d->frozen_tiyin,
                'second' => $d->proposal !== null,
                'waiting' => $d->appeal_until ? Dates::moment($d->appeal_until) : null,
                'appealed' => $d->appealed_at !== null,
            ]),
            'frozenTotal' => (int) $open->sum('frozen_tiyin'),
            'selected' => $current ? $this->detail($current, $viewer) : null,
        ];
    }

    /** @return array<string, mixed> */
    private function detail(Dispute $d, User $viewer): array
    {
        $o = $d->order;
        $events = $d->events()->with('actor', 'media')->get();
        $files = fn (DisputeEvent $e) => $e->getMedia('files')->map(fn ($m) => ['name' => $m->file_name, 'url' => route('orders.file', [$o->id, $m]), 'image' => str_starts_with((string) $m->mime_type, 'image/')])->values();
        $reply = $events->where('type', 'seller_reply');
        $appeal = $events->firstWhere('type', 'appealed');
        $sellerAppeal = $appeal?->actor_id === $o->seller->user_id;
        $chat = Message::where('order_id', $o->id)->latest('id')->limit(5)->get()->reverse()->values();

        return [
            'id' => $d->id,
            'number' => $d->number,
            'stage' => $d->order_stage_id ? $d->stage->code : (string) $o->status_before_dispute,
            'order' => ['id' => $o->id, 'number' => $o->number, 'type' => $o->request->furnitureType->localizedName(), 'total' => $o->total_tiyin],
            'buyer' => (string) $o->buyer->name,
            'seller' => $o->seller->brand_name,
            'openedAt' => Dates::moment($d->created_at->copy()->setTimezone(config('app.timezone'))),
            'frozen' => $d->frozen_tiyin,
            // Ustaga avval o‘tgan pul: bosqich to‘lovlari va oldingi nizo qarorlari. Bu qaror ularni qaytarmaydi (FUNC-106)
            'paidOut' => (int) AuditLog::where('event', 'order.stage_released')->where('subject_type', $o->getMorphClass())->where('subject_id', $o->id)
                ->get()->sum(fn (AuditLog $a) => (int) $a->meta['amount']) + (int) $o->disputes()->sum('release_tiyin'),
            'hours' => (int) max(0, floor(now()->diffInMinutes($d->deadline_at, false) / 60)),
            'needsSecond' => $this->disputes->needsSecond($d->frozen_tiyin),
            'proposal' => $d->proposal ? [
                'mine' => $d->proposal['by'] === $viewer->id,
                'by' => User::whereKey($d->proposal['by'])->value('name'),
                'decision' => $d->proposal['decision'],
                'refund' => $d->proposal['refund'],
                'justification' => $d->proposal['justification'],
            ] : null,
            'ruling' => $d->ruling ? [
                'by' => User::whereKey($d->ruling['by'])->value('name'),
                'decision' => $d->ruling['decision'],
                'refund' => $d->ruling['refund'],
                'justification' => $d->ruling['justification'],
                'mine' => in_array($viewer->id, $d->deciders(), true),
                'until' => $d->appeal_until ? Dates::moment($d->appeal_until) : null,
            ] : null,
            'appeal' => $appeal ? ['seller' => $sellerAppeal, 'body' => $appeal->body] : null,
            'extended' => $d->extended_at !== null,
            'reasons' => $d->reasons,
            'description' => $d->description,
            'buyerFiles' => $events->where('type', '!=', 'seller_reply')->reject(fn (DisputeEvent $e) => $sellerAppeal && $e->is($appeal))->flatMap($files)->values(),
            'sellerReply' => $reply->map(fn (DisputeEvent $e) => $e->body)->filter()->implode("\n") ?: null,
            'sellerFiles' => ($sellerAppeal ? $reply->concat([$appeal]) : $reply)->flatMap($files)->values(),
            'chat' => $chat->map(fn (Message $m) => [
                'mine' => $m->user_id === $o->buyer_id,
                'name' => $m->user_id === $o->buyer_id ? (string) $o->buyer->name : $o->seller->brand_name,
                'day' => Dates::day($m->created_at->copy()->setTimezone(config('app.timezone'))),
                'text' => $m->body ?? $m->caption,
            ]),
            'measurement' => MeasurementView::make($o),
            'chatCount' => Message::where('order_id', $o->id)->count(),
        ];
    }
}
