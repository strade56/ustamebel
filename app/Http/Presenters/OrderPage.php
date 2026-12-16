<?php

namespace App\Http\Presenters;

use App\Domain\Ledger\Ledger;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Payments\PaymentService;
use App\Models\AuditLog;
use App\Models\Dispute;
use App\Models\DisputeEvent;
use App\Models\Order;
use App\Models\OrderStage;
use App\Models\User;
use App\Support\Phone;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/** Kuzatuv sahifasi (Kuzatuv-mobil/desktop/nizo/yopilgan) uchun props. */
class OrderPage
{
    public function __construct(private Ledger $ledger, private OrderStateMachine $machine, private PaymentService $payments) {}

    /** @return array<string, mixed> */
    public function build(Order $order, User $viewer): array
    {
        $order->load('stages.evidence.media', 'seller.district', 'seller.user', 'request.furnitureType', 'request.district', 'request.estimate', 'offer', 'measurer', 'payments');
        $stages = $order->stages->keyBy('code');
        $roles = $this->machine->roles($order, $viewer);
        $isBuyer = in_array('buyer', $roles, true);
        $request = $order->request;
        $p = $request->estimate?->params;

        $log = AuditLog::where('subject_type', $order->getMorphClass())->where('subject_id', $order->id)->orderByDesc('id')->get();
        $released = $log->where('event', 'order.stage_released')->sum(fn (AuditLog $a) => (int) $a->meta['amount']);
        $escrow = $this->ledger->balance(Ledger::escrow($order->id));
        $payable = $stages->first(fn (OrderStage $s) => $this->payments->isPayable($order, $s));

        return [
            'id' => $order->id,
            'number' => $order->number,
            'status' => $order->status,
            'statusBefore' => $order->status_before_dispute,
            'role' => $isBuyer ? 'buyer' : ($roles[0] ?? 'viewer'),
            'type' => $request->furnitureType->localizedName(),
            'dims' => $p ? "{$p['w']} × {$p['h']} × {$p['d']} mm" : null,
            'doors' => $p['doors'] ?? null,
            'material' => $order->offer->material,
            'address' => $request->address ?: $request->district->localizedName(),
            'startedAt' => $this->day($order->created_at),
            'deadline' => $order->deadline_at ? $this->day($order->deadline_at) : null,
            'daysLeft' => $order->deadline_at ? (int) max(0, now()->startOfDay()->diffInDays($order->deadline_at->copy()->startOfDay(), false)) : null,
            'isLate' => $order->is_late,
            'total' => $order->total_tiyin,
            'warrantyMonths' => $order->offer->warranty_months,
            'warrantyUntil' => $order->closed_at && $order->offer->warranty_months
                ? $this->day($order->closed_at->copy()->addMonths($order->offer->warranty_months), year: true) : null,
            'closedAt' => $order->closed_at ? $this->day($order->closed_at) : null,
            'durationDays' => $order->closed_at ? (int) $order->created_at->startOfDay()->diffInDays($order->closed_at->copy()->startOfDay()) : null,
            'master' => [
                ...$order->seller->summary(),
                'phone' => Phone::format($order->seller->user->phone),
                'experience' => $order->seller->experience_since ? now()->year - $order->seller->experience_since : null,
            ],
            'measurer' => $order->measurer?->name,
            'escrow' => [
                'released' => (int) $released,
                'escrow' => $escrow,
                'upcoming' => max(0, $order->total_tiyin - (int) $released - $escrow),
                'total' => $order->total_tiyin,
            ],
            'stages' => $order->stages->map(fn (OrderStage $s) => [
                'code' => $s->code,
                'status' => $s->status,
                'amount' => $s->amount_tiyin,
                'due' => $s->due_at ? $this->day($s->due_at) : null,
                'done' => $s->confirmed_at ? $this->day($s->confirmed_at) : null,
                'funded' => $s->funded_at ? $this->day($s->funded_at) : null,
                'provider' => $order->payments->first(fn ($pay) => $pay->status === 'paid' && in_array($s->code, $pay->stage_codes, true))?->provider,
                'submittedAt' => $s->submitted_at ? $this->moment($s->submitted_at) : null,
                'note' => $s->submitted_at ? $this->submitNote($log, $s->code) : null,
                'photos' => $s->evidence->filter(fn ($e) => $e->kind === 'photo')->map(fn ($e) => $this->fileUrl($order, $e->getFirstMedia('file')))->filter()->values(),
                'acts' => $s->evidence->filter(fn ($e) => $e->kind === 'act_pdf')->map(fn ($e) => [
                    'url' => $this->fileUrl($order, $e->getFirstMedia('file')),
                    'name' => $e->getFirstMedia('file')?->file_name,
                ])->filter(fn (array $a) => $a['url'] !== null)->values(),
            ])->values(),
            'actions' => [
                'pay' => $isBuyer && $payable ? $payable->code : null,
                'approveEstimate' => $isBuyer && $order->status === 'estimate_approval' && $stages['estimate']->status === 'awaiting_confirmation',
                'confirm' => $isBuyer ? match (true) {
                    $order->status === 'production' && $stages['production']->status === 'awaiting_confirmation' => 'production',
                    $order->status === 'acceptance' => 'acceptance',
                    default => null,
                } : null,
                'dispute' => (bool) array_intersect($roles, ['buyer', 'seller']) && isset(OrderStateMachine::TRANSITIONS[$order->status]['disputed']),
            ],
            'history' => $this->history($log),
            'dispute' => $this->dispute($order),
        ];
    }

    /** @param Collection<int, AuditLog> $log */
    private function submitNote(Collection $log, string $code): ?string
    {
        $row = $log->firstWhere('event', 'order.stage_submitted');

        return $row && ($row->meta['stage'] ?? null) === $code ? ($row->meta['note'] ?? null) : null;
    }

    /**
     * "Faoliyat tarixi": audit jurnalidan, yangisi birinchi.
     *
     * @param  Collection<int, AuditLog>  $rows
     * @return list<array<string, mixed>>
     */
    private function history(Collection $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            $m = $r->meta ?? [];
            $item = match ($r->event) {
                'order.created' => [__('history.created'), null, null],
                'order.stage_funded' => [__('history.funded', [
                    'stage' => __('order.stage.'.(count($m['stages']) > 1 ? 'all' : $m['stages'][0])),
                    'provider' => __('payment.provider.'.$m['provider']),
                ]), $m['amount'], null],
                'order.stage_released' => [__('history.released.'.$m['stage']), $m['amount'], 'success'],
                'order.stage_submitted' => [__('history.submitted', ['n' => $m['photos'] ?? 0]), null, null],
                'order.refunded' => [__('history.refunded'), $m['amount'], null],
                'order.transition' => match (true) {
                    $r->to === 'estimate_approval' && $r->from === 'measuring' => [__('history.measured'), null, null],
                    $r->to === 'acceptance' && $r->from === 'installation' => [__('history.installed'), null, null],
                    $r->to === 'disputed' => [__('history.disputed'), null, 'danger'],
                    $r->from === 'disputed' => [__('history.dispute_closed'), null, null],
                    $r->to === 'cancelled' => [__('history.cancelled'), null, null],
                    default => null,
                },
                default => null,
            };
            if ($item) {
                $out[] = ['at' => $this->moment($r->created_at), 'text' => $item[0], 'amount' => $item[1], 'tone' => $item[2]];
            }
        }

        return $out;
    }

    /** @return array<string, mixed>|null */
    private function dispute(Order $order): ?array
    {
        /** @var Dispute|null $d */
        $d = $order->disputes()->with('events.media', 'events.actor', 'stage')->latest('id')->first();
        if (! $d || ($d->status === 'resolved' && $order->status !== 'disputed')) {
            return null;
        }

        return [
            'id' => $d->id,
            'number' => $d->number,
            'stage' => $d->stage?->code,
            'reasons' => $d->reasons,
            'description' => $d->description,
            'status' => $d->status,
            'openedAt' => $this->day($d->created_at),
            'deadline' => $this->moment($d->deadline_at),
            'frozen' => $d->frozen_tiyin,
            'mine' => $d->opened_by === auth()->id(),
            'files' => $d->events->first()?->getMedia('files')->map(fn (Media $m) => ['url' => $this->fileUrl($order, $m), 'video' => str_starts_with($m->mime_type, 'video/')])->values() ?? [],
            'events' => $d->events->map(fn (DisputeEvent $e) => [
                'type' => $e->type,
                'body' => $e->type === 'opened' ? null : $e->body,
                'at' => $this->moment($e->created_at),
                'mine' => $e->actor_id === auth()->id(),
                'photos' => $e->getMedia('files')->filter(fn (Media $m) => ! str_starts_with($m->mime_type, 'video/'))->count(),
                'videos' => $e->getMedia('files')->filter(fn (Media $m) => str_starts_with($m->mime_type, 'video/'))->count(),
            ])->values(),
        ];
    }

    private function fileUrl(Order $order, ?Media $media): ?string
    {
        return $media ? route('orders.file', [$order, $media]) : null;
    }

    /** "13-dek" (yil bilan: "9-dekabr, 2028") */
    private function day(?CarbonInterface $d, bool $year = false): string
    {
        if (! $d) {
            return '';
        }

        return $year
            ? __('date.day_month', ['d' => $d->day, 'm' => __('date.month.'.$d->month)]).', '.$d->year
            : __('date.day_month', ['d' => $d->day, 'm' => __('date.month_short.'.$d->month)]);
    }

    /** "13-dek, 11:42" */
    private function moment(CarbonInterface $d): string
    {
        return $this->day($d).', '.$d->format('H:i');
    }
}
