<?php

namespace App\Domain\Orders;

use App\Domain\Ledger\Ledger;
use App\Models\AuditLog;
use App\Models\MeasurementReport;
use App\Models\Order;
use App\Models\OrderStage;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Buyurtma holatlari — yagona joy (PLAN §2). Order::status boshqa yo‘l bilan o‘zgarmaydi.
 * Rollar: buyer, seller, measurer, moderator, system (to‘lov callback’i, scheduler — actor = null).
 */
class OrderStateMachine
{
    /** Asosiy oqim (nizodan keyin davom etish uchun "keyingi holat"). */
    public const FLOW = ['awaiting_advance', 'measuring', 'estimate_approval', 'production', 'installation', 'acceptance', 'closed'];

    private const DISPUTE = ['buyer', 'seller'];

    /** Pul ustaga o‘tgach ikkinchi taraf roziligi ham kerak (freeCancel). */
    private const PARTIES = ['buyer', 'seller'];

    /** from => [to => ruxsat etilgan rollar] */
    public const TRANSITIONS = [
        'awaiting_advance' => ['measuring' => ['system'], 'cancelled' => ['buyer', 'seller', 'system']],
        'measuring' => ['estimate_approval' => ['measurer'], 'cancelled' => self::PARTIES, 'disputed' => self::DISPUTE],
        'estimate_approval' => ['production' => ['system'], 'measuring' => ['moderator'], 'cancelled' => self::PARTIES, 'disputed' => self::DISPUTE],
        'production' => ['installation' => ['system'], 'cancelled' => self::PARTIES, 'disputed' => self::DISPUTE],
        'installation' => ['acceptance' => ['seller'], 'cancelled' => self::PARTIES, 'disputed' => self::DISPUTE],
        'acceptance' => ['closed' => ['buyer', 'system'], // system — xaridor jim qolganda (EscrowService::autoConfirm)
            'cancelled' => self::PARTIES, 'disputed' => self::DISPUTE],
        // Moderator qarori (system — shikoyat muddati o‘tgach e’lon qilingan qaror bajarilganda): to‘liq qaytarish → bekor; qisman/chiqarish → resumeStatus(); asossiz → nizodan oldingi holat.
        // Nizoni ochgan taraf yopsa ("kelishdik") — aynan nizodan oldingi holatga qaytadi (guard; kim ochganini DisputeService tekshiradi).
        'disputed' => [
            'cancelled' => ['moderator', 'system'],
            'measuring' => ['moderator', 'system', ...self::DISPUTE],
            'estimate_approval' => ['moderator', 'system', ...self::DISPUTE],
            'production' => ['moderator', 'system', ...self::DISPUTE],
            'installation' => ['moderator', 'system', ...self::DISPUTE],
            'acceptance' => ['moderator', 'system', ...self::DISPUTE],
            'closed' => ['moderator', 'system'],
        ],
        'closed' => [],
        'cancelled' => [],
    ];

    /** Holatga kirganda: qaysi bosqich tasdiqlanadi va qaysi biri faollashadi. */
    private const ENTER = [
        'measuring' => ['advance', 'measurement', 'active'],
        'estimate_approval' => ['measurement', 'estimate', 'awaiting_confirmation'],
        'production' => ['estimate', 'production', 'active'],
        'installation' => ['production', 'installation', 'active'],
        'acceptance' => ['installation', 'acceptance', 'awaiting_confirmation'],
        'closed' => ['acceptance', 'closed', 'confirmed'],
    ];

    public function __construct(private Ledger $ledger) {}

    public function can(Order $order, string $to, ?User $actor): bool
    {
        return $this->check($order, $to, $actor) === null;
    }

    /**
     * @param  array<string, mixed>  $meta
     *
     * @throws OrderTransitionException
     */
    public function transition(Order $order, string $to, ?User $actor, ?string $reason = null, array $meta = []): Order
    {
        return DB::transaction(function () use ($order, $to, $actor, $reason, $meta) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;
            if ($error = $this->check($locked, $to, $actor)) {
                throw new OrderTransitionException($error, $from, $to);
            }

            $this->apply($locked, $from, $to);
            AuditLog::record('order.transition', $locked, [
                'actor_id' => $actor?->id,
                'from' => $from,
                'to' => $to,
                'reason' => $reason,
                'meta' => $meta ?: null,
            ]);

            $order->setRawAttributes($locked->getAttributes(), true);

            return $order;
        });
    }

    /** Xato kaliti (order.error.*) yoki null. */
    private function check(Order $order, string $to, ?User $actor): ?string
    {
        $allowed = self::TRANSITIONS[$order->status][$to] ?? null;
        if ($allowed === null) {
            return 'order.error.transition';
        }
        $roles = array_values(array_intersect($allowed, $this->roles($order, $actor)));
        if (! $roles) {
            return 'order.error.role';
        }

        return $this->guard($order, $to, $roles, $actor);
    }

    /** @return list<string> */
    public function roles(Order $order, ?User $actor): array
    {
        if (! $actor) {
            return ['system'];
        }

        return array_keys(array_filter([
            'buyer' => $actor->id === $order->buyer_id,
            'seller' => $actor->id === $order->seller->user_id,
            // O‘lchovchi faqat o‘lchash bosqichida ko‘radi (SEC-11)
            'measurer' => $order->status === 'measuring' && $order->measurer_id !== null && $actor->id === $order->measurer_id,
            // 2FA o‘tmagan xodim veb-sessiyada moderator hisoblanmaydi (NEW-001); CLI/navbatda sessiya yo‘q
            'moderator' => $actor->hasAnyRole(['moderator', 'admin']) && ! $this->pending2fa(),
        ]));
    }

    /** Sessiya ataylab shu yerda o‘qiladi: chaqiruvchiga ko‘chirilsa, bitta unutilgan joy himoyani jim o‘chiradi (ARCH-25). */
    private function pending2fa(): bool
    {
        return config('auth.staff_2fa') && request()->hasSession() && ! request()->session()->get('2fa_ok');
    }

    /** @param list<string> $roles shu o‘tish uchun aktyorning mos rollari */
    private function guard(Order $order, string $to, array $roles, ?User $actor): ?string
    {
        if ($order->status === 'disputed') {
            $prev = (string) $order->status_before_dispute;
            $ruling = (bool) array_intersect(['moderator', 'system'], $roles);
            $ok = $to === $prev
                || ($ruling && ($to === 'cancelled' || $to === $this->next($prev)));

            // Moderator keyingi bosqichga o‘tkazganda ham o‘sha bosqich avansi to‘langan bo‘lishi shart (FUNC-08)
            if ($ok && $to !== 'cancelled' && $to === $this->next($prev) && $ruling && in_array($to, ['production', 'installation'], true)
                && ! $order->stage($to)->funded_at) {
                return 'order.error.not_funded';
            }

            return $ok ? null : 'order.error.resume';
        }

        return match ($to) {
            'cancelled' => ! $actor || $this->freeCancel($order, $actor) || ($order->cancel_requested_by && $order->cancel_requested_by !== $actor->id)
                ? null : 'order.error.cancel_agreement',
            'measuring' => match (true) {
                ! $order->stage('advance')->funded_at => 'order.error.not_funded',
                // Qayta o‘lchash: faqat xaridor smetani tasdiqlaguncha (avans hali ustaga o‘tmagan)
                $order->status === 'estimate_approval' && $order->stage('estimate')->confirmed_at => 'order.error.transition',
                default => null,
            },
            'production' => match (true) {
                ! $order->stage('production')->funded_at => 'order.error.not_funded',
                ! $order->stage('estimate')->confirmed_at => 'order.error.not_confirmed',
                default => null,
            },
            'installation' => match (true) {
                ! $order->stage('production')->confirmed_at => 'order.error.not_confirmed',
                ! $order->stage('installation')->funded_at => 'order.error.not_funded',
                default => null,
            },
            'acceptance' => $this->hasEvidence($order) ? null : 'order.error.evidence',
            default => null,
        };
    }

    /**
     * Bir taraf o‘zi bekor qila oladimi (FUNC-11): ustaga hali pul o‘tmagan, xaridorga to‘liq qaytadi.
     * Nizo qarori bilan pul olgan usta bir tomonlama chiqib keta olmaydi. Qolgan holatlarda ikkinchi taraf roziligi kerak.
     */
    public function freeCancel(Order $order, User $actor): bool
    {
        $early = in_array($order->status, ['awaiting_advance', 'measuring'], true)
            || ($order->status === 'estimate_approval' && ! $order->stage('estimate')->confirmed_at);

        return $early && ($actor->id === $order->buyer_id
            || ! $order->disputes()->where('status', 'resolved')->whereIn('resolution', ['release', 'partial'])->exists());
    }

    /** O‘rnatishni yakunlash: kamida bitta foto va dalolatnoma (PLAN §2 guard’lar). */
    private function hasEvidence(Order $order): bool
    {
        $kinds = $order->stage('installation')->evidence()->pluck('kind');

        return $kinds->contains('photo') && $kinds->contains('act_pdf');
    }

    /**
     * Nizodan keyin buyurtma davom etadigan holat: nizodan oldingisidan keyingisi; keyingi bosqich avansi
     * hali to‘lanmagan bo‘lsa — nizo bo‘lgan bosqichning o‘zi (qaror chiqadi, buyurtma qotib qolmaydi, NEW-008).
     */
    public function resumeStatus(Order $order): string
    {
        $prev = (string) $order->status_before_dispute;
        // O‘lchov hali qilinmagan: smetaga o‘tib bo‘lmaydi, o‘lchash davom etadi (FUNC-104)
        if ($prev === 'measuring' && ! MeasurementReport::where('order_id', $order->id)->exists()) {
            return $prev;
        }
        $next = $this->next($prev) ?? $prev;
        if (in_array($next, ['production', 'installation'], true) && ! $order->stage($next)->funded_at) {
            return $prev;
        }

        return $next;
    }

    private function next(string $status): ?string
    {
        $i = array_search($status, self::FLOW, true);

        return $i === false ? null : (self::FLOW[$i + 1] ?? null);
    }

    /**
     * Xaridor tasdiq va to‘lovni necha to‘liq kun kutdirgan bo‘lsa, qolgan muddatlar shuncha suriladi (FUNC-115).
     *
     * @param  Collection<array-key, OrderStage>  $stages
     */
    private function shiftDeadlines(Order $order, Collection $stages, string $to, ?CarbonInterface $waitingSince): void
    {
        $days = in_array($to, ['production', 'installation'], true) && $waitingSince ? (int) $waitingSince->diffInDays(now()) : 0;
        if ($days < 1) {
            return;
        }
        foreach ($to === 'production' ? ['production', 'installation'] : ['installation'] as $code) {
            $stages[$code]->update(['due_at' => $stages[$code]->due_at?->copy()->addDays($days)]);
        }
        $order->deadline_at = $order->deadline_at?->copy()->addDays($days);
    }

    private function apply(Order $order, string $from, string $to): void
    {
        $now = now();
        $stages = $order->stages()->get()->keyBy('code');

        if ($to === 'disputed') {
            $order->status_before_dispute = $from;
            $stages->first(fn ($s) => in_array($s->status, ['active', 'awaiting_confirmation', 'awaiting_funding'], true))?->update(['status' => 'disputed']);
            $this->ledger->freeze(Ledger::escrow($order->id)); // nizo: escrowdan hech kim ololmaydi
        } elseif ($from === 'disputed' && $to === $order->status_before_dispute) {
            // Usta ishlayotgan bosqich nizo tufayli to‘xtab turgan kunlar uning muddatidan olinmaydi; topshirilgan ishda tasdiq kutilgan vaqt keyin suriladi
            $this->shiftDeadlines($order, $stages, $to, $stages->get($to)?->submitted_at ? null : $order->disputes()->latest('id')->first()?->created_at);
            // Nizo yopildi ("kelishdik"): to‘xtagan bosqich o‘z holatiga qaytadi
            $stages->where('status', 'disputed')->each(fn ($s) => $s->update(['status' => match (true) {
                in_array($s->code, OrderStage::PAID, true) && ! $s->funded_at => 'awaiting_funding',
                $s->submitted_at !== null || $s->code === 'acceptance' => 'awaiting_confirmation',
                default => 'active',
            }]));
        } elseif ($to !== 'cancelled' && isset(self::ENTER[$to])) {
            [$done, $active, $state] = self::ENTER[$to];
            $this->shiftDeadlines($order, $stages, $to, $stages[$done]->submitted_at);
            $stages[$done]->update(['status' => 'confirmed', 'confirmed_at' => $stages[$done]->confirmed_at ?? $now]);
            $stages[$active]->update([
                'status' => $state,
                ...($state === 'confirmed' ? ['confirmed_at' => $now] : []),
                ...($state === 'awaiting_confirmation' ? ['submitted_at' => $now] : []), // 72 soat eslatmasi shundan sanaladi
            ]);
        }

        if ($from === 'estimate_approval' && $to === 'measuring') { // qayta o‘lchash (FUNC-13)
            $stages['measurement']->update(['confirmed_at' => null]);
            $stages['estimate']->update(['status' => 'pending', 'submitted_at' => null, 'reminder_sent_at' => null]);
            $order->proposed_total_tiyin = $order->estimate_note = null;
            $order->is_late = false;
        }
        // Bekor taklifi faqat o‘zi berilgan holatda amal qiladi
        $order->forceFill(['cancel_requested_by' => null, 'cancel_reason' => null, 'cancel_refund_tiyin' => null]);

        if ($from === 'disputed') {
            $order->status_before_dispute = null;
            $this->ledger->unfreeze(Ledger::escrow($order->id));
        }
        if ($to === 'closed') {
            $order->closed_at = $now;
        }

        $order->transitioning = true;
        try {
            $order->status = $to;
            $order->save();
        } finally {
            $order->transitioning = false;
        }
        if ($to === 'closed') {
            $order->seller()->update(['orders_done' => Order::where('seller_id', $order->seller_id)->where('status', 'closed')->count()]);
        }
    }
}
