<?php

namespace App\Http\Presenters;

use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\LedgerAccount;
use App\Domain\Orders\EscrowService;
use App\Domain\Orders\OrderStateMachine;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\OrderStage;
use App\Models\Seller;
use App\Models\WarrantyClaim;
use App\Support\Dates;
use App\Support\Phone;

/** Sotuvchi kanbani (Buyurtmalar-kanban): ustunlar, kartalar va tanlangan buyurtma paneli. */
class SellerOrders
{
    /** Ustunlar tartibi; "disputed" faqat nizo bo‘lsa ko‘rinadi. */
    public const COLUMNS = ['measuring', 'estimate_approval', 'production', 'installation', 'acceptance', 'disputed'];

    /** Bosqichni yopish uchun kamida shuncha foto. */
    public const MIN_PHOTOS = 3;

    /** @return array<string, mixed> */
    public function build(Seller $seller, ?int $selected): array
    {
        $orders = Order::where('seller_id', $seller->id)->whereIn('status', self::COLUMNS)
            ->with('stages', 'request.furnitureType', 'request.district', 'request.estimate', 'buyer', 'seller.user')->latest('id')->get();
        $escrow = LedgerAccount::whereIn('code', $orders->map(fn (Order $o) => Ledger::escrow($o->id))->all())->pluck('balance_tiyin', 'code');
        $exported = AuditLog::where('event', 'order.ican_exported')->where('subject_type', (new Order)->getMorphClass())
            ->whereIn('subject_id', $orders->pluck('id'))->pluck('subject_id')->all();

        $cards = $orders->map(fn (Order $o) => $this->card($o, (int) ($escrow[Ledger::escrow($o->id)] ?? 0)));
        $current = $orders->firstWhere('id', $selected) ?? $orders->firstWhere('status', 'production');

        return [
            'columns' => collect(self::COLUMNS)->map(fn (string $c) => ['key' => $c, 'items' => $cards->where('status', $c)->values()])
                ->filter(fn (array $col) => $col['key'] !== 'disputed' || $col['items']->isNotEmpty())->values(),
            'total' => $cards->count(),
            // Yopilgan buyurtma kanbanda yo‘q: javob kutayotgan kafolat murojaatlari alohida (FUNC-14)
            'claims' => WarrantyClaim::with('order')->where('status', 'open')->whereRelation('order', 'seller_id', $seller->id)->orderBy('due_at')->get()
                ->map(fn (WarrantyClaim $c) => ['id' => $c->id, 'order' => $c->order_id, 'number' => $c->order->number, 'due' => Dates::moment($c->due_at)]),
            'escrowTotal' => (int) $cards->sum('escrow'),
            'selected' => $current ? $this->detail($current, $cards->firstWhere('id', $current->id) ?? [], in_array($current->id, $exported, true)) : null,
        ];
    }

    /** @return array<string, mixed> */
    private function card(Order $o, int $escrow): array
    {
        $stages = $o->stages->keyBy('code');
        $p = $o->request->estimate?->params;
        $due = match ($o->status) {
            'measuring' => $stages['measurement']->due_at,
            'production' => $stages['production']->due_at,
            'installation' => $stages['installation']->due_at,
            default => null,
        };

        return [
            'id' => $o->id,
            'number' => $o->number,
            'status' => $o->status,
            'type' => $o->request->furnitureType->localizedName(),
            'doors' => $p['doors'] ?? null,
            'buyer' => $o->buyer->name,
            'district' => $o->request->district->localizedName(),
            'total' => $o->total_tiyin,
            'escrow' => $escrow,
            'done' => $o->stages->where('status', 'confirmed')->count(),
            'steps' => count(OrderStage::CODES),
            'due' => $due ? Dates::day($due) : null,
            'slot' => $o->status === 'measuring' ? $o->request->preferred_slot : null,
            'daysLeft' => $due && in_array($o->status, ['production', 'installation'], true)
                ? (int) max(0, now()->startOfDay()->diffInDays($due->copy()->startOfDay(), false)) : null,
            'late' => $o->is_late,
            'estimateDraft' => $o->status === 'estimate_approval' && $stages['estimate']->status === 'active',
        ];
    }

    /**
     * @param  array<string, mixed>  $card
     * @return array<string, mixed>
     */
    private function detail(Order $o, array $card, bool $exported): array
    {
        $code = in_array($o->status, ['production', 'installation'], true) ? $o->status : null;
        $stage = $code ? $o->stage($code) : null;
        $fee = $stage ? intdiv((int) $stage->amount_tiyin * $o->commission_bps + 5000, 10_000) : 0;

        return [
            ...$card,
            'phone' => Phone::format($o->buyer->phone),
            'stageStatus' => $stage?->status,
            'canSubmit' => $stage?->status === 'active',
            'photos' => $stage ? $stage->evidence()->where('kind', 'photo')->count() : 0,
            'payout' => $stage ? (int) $stage->amount_tiyin - $fee : 0,
            'commissionPct' => rtrim(rtrim(number_format($o->commission_bps / 100, 1, '.', ''), '0'), '.'),
            'canRevise' => app(EscrowService::class)->canRevise($o),
            'proposed' => $o->proposed_total_tiyin,
            // Xaridor rad etgan bo‘lsa usta panelda ko‘rsin (QA2-006): oxirgi narx-hodisasi 'declined'
            'revisionDeclined' => $o->proposed_total_tiyin === null && AuditLog::where('subject_type', $o->getMorphClass())->where('subject_id', $o->id)
                ->whereIn('event', ['order.revision_proposed', 'order.revision_declined', 'order.revision_accepted'])->latest('id')->value('event') === 'order.revision_declined',
            'canIcan' => $o->status === 'production' && ! app()->isProduction(), // shortcut: ICan formati kelguncha prodda yashirin (eksport hali stub)
            'icanSent' => $exported,
            'minPhotos' => self::MIN_PHOTOS,
            'measurement' => MeasurementView::make($o),
            'cancel' => CancelView::make($o, $o->seller->user),
            'dispute' => isset(OrderStateMachine::TRANSITIONS[$o->status]['disputed']),
        ];
    }
}
