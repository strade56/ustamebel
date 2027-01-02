<?php

namespace App\Http\Presenters;

use App\Domain\Ledger\Ledger;
use App\Domain\Orders\EscrowService;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\WarrantyService;
use App\Domain\Payments\PaymentService;
use App\Models\AuditLog;
use App\Models\Dispute;
use App\Models\DisputeEvent;
use App\Models\Order;
use App\Models\OrderStage;
use App\Models\Review;
use App\Models\User;
use App\Models\WarrantyClaim;
use App\Support\Dates;
use App\Support\Phone;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/** Kuzatuv sahifasi (Kuzatuv-mobil/desktop/nizo/yopilgan) uchun props. */
class OrderPage
{
    public function __construct(private Ledger $ledger, private OrderStateMachine $machine, private PaymentService $payments, private EscrowService $escrow) {}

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
            'material' => implode(' · ', array_filter([$order->offer->material, $order->offer->hardware])) ?: null,
            'address' => $request->address ?: $request->district->localizedName(),
            'startedAt' => $this->day($order->created_at),
            'deadline' => $order->deadline_at ? $this->day($order->deadline_at) : null,
            'daysLeft' => $order->deadline_at ? (int) max(0, now()->startOfDay()->diffInDays($order->deadline_at->copy()->startOfDay(), false)) : null,
            'estimateNote' => $stages['estimate']->submitted_at ? $order->estimate_note : null,
            'isLate' => $order->is_late,
            'total' => $order->total_tiyin,
            'reviewRating' => Review::withoutGlobalScope('visible')->where('order_id', $order->id)->value('rating'),
            'warrantyMonths' => $order->offer->warranty_months,
            'warrantyUntil' => ($until = $order->warrantyUntil()) ? $this->day($until, year: true) : null,
            'warranty' => [
                'canClaim' => $isBuyer && app(WarrantyService::class)->canClaim($order),
                'claims' => $order->warrantyClaims()->with('media')->latest('id')->get()->map(fn (WarrantyClaim $c) => [
                    'id' => $c->id,
                    'status' => $c->status,
                    'description' => $c->description,
                    'reply' => $c->reply,
                    'photos' => $c->getMedia('photos')->map(fn (Media $m) => $this->fileUrl($order, $m))->values(),
                    'date' => $this->day($c->created_at, year: true),
                    'due' => $this->moment($c->due_at),
                    'escalated' => $c->escalated_at !== null,
                    'canAnswer' => $c->status === 'open' && in_array('seller', $roles, true),
                    'canResolve' => $isBuyer && $c->status !== 'resolved',
                    'canEscalate' => $isBuyer && $c->canEscalate(),
                ]),
            ],
            'closedAt' => $order->closed_at ? $this->day($order->closed_at) : null,
            'durationDays' => $order->closed_at ? (int) $order->created_at->startOfDay()->diffInDays($order->closed_at->copy()->startOfDay()) : null,
            'master' => [
                ...$order->seller->summary(),
                // Avansdan oldin yopiq: kelishuv platformadan tashqariga chiqmasin (COMP-13)
                'phone' => $stages['advance']->funded_at ? Phone::format($order->seller->user->phone) : null,
                'experience' => $order->seller->experience_since ? now()->year - $order->seller->experience_since : null,
            ],
            'measurer' => $order->measurer?->name,
            'measurement' => MeasurementView::make($order),
            'cancel' => CancelView::make($order, $viewer),
            // Pul o‘tmasdan bekor bo‘lgan: xaridor o‘sha so‘rovning boshqa takliflarini tanlashi mumkin (FUNC-112)
            'offersUrl' => $isBuyer && $order->status === 'cancelled' && $request->status === 'closed' ? route('requests.offers', $request, false) : null,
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
                'settled' => $this->escrow->settledByDispute($order, $s),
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
            // Xaridor jim qolsa, kutayotgan bosqich shu kuni avtomatik tasdiqlanadi (COMP-14)
            'autoConfirm' => ($auto = $stages->map(fn (OrderStage $s) => $this->escrow->autoConfirmAt($order, $s))->filter()->first()) ? $this->moment($auto) : null,
            'actions' => [
                'pay' => $isBuyer && $payable ? $payable->code : null,
                'revision' => $isBuyer && $order->proposed_total_tiyin !== null && $order->status === 'estimate_approval' ? $order->proposed_total_tiyin : null,
                'approveEstimate' => $isBuyer && $order->status === 'estimate_approval' && $stages['estimate']->status === 'awaiting_confirmation',
                'confirm' => $isBuyer ? match (true) {
                    $order->status === 'production' && $stages['production']->status === 'awaiting_confirmation' => 'production',
                    $order->status === 'acceptance' => 'acceptance',
                    default => null,
                } : null,
                'dispute' => (bool) array_intersect($roles, ['buyer', 'seller']) && isset(OrderStateMachine::TRANSITIONS[$order->status]['disputed']),
            ],
            'history' => $this->history($log, $order),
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
    private function history(Collection $rows, Order $order): array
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
                'order.estimate_sent' => [__('history.estimate_sent'), $m['total'], null],
                'order.stage_released' => [__('history.released.'.$m['stage']), $m['amount'], 'success'],
                'order.stage_submitted' => [__('history.submitted.'.$m['stage'], ['n' => $m['photos'] ?? 0]), null, null],
                'order.auto_confirmed' => [__('history.auto_confirmed'), null, null],
                'order.refunded' => [__('history.refunded'), $m['amount'], null],
                'order.cancel_proposed' => [__('history.cancel_proposed', ['reason' => $r->reason]), $m['refund'], null],
                'order.warranty_opened', 'order.warranty_answered', 'order.warranty_escalated', 'order.warranty_resolved' => [__('history.'.substr($r->event, 6)), null, null],
                'order.cancel_declined' => [__('history.cancel_declined'), null, null],
                'order.transition' => match (true) {
                    $r->to === 'estimate_approval' && $r->from === 'measuring' => [__('history.measured'), null, null],
                    $r->to === 'acceptance' && $r->from === 'installation' => [__('history.installed'), null, null],
                    $r->to === 'disputed' => [__('history.disputed'), null, 'danger'],
                    $r->from === 'disputed' => [__('history.dispute_closed'), null, null],
                    $r->to === 'cancelled' => [__('history.cancelled').(isset($m['note']) ? ' · '.$m['note'] : ''), null, null],
                    $r->to === 'measuring' && $r->from === 'estimate_approval' => [__('history.remeasure', ['reason' => $r->reason]), null, null],
                    default => null,
                },
                default => null,
            };
            if ($item) {
                $out[] = ['ts' => $r->created_at, 'at' => $this->moment($r->created_at), 'text' => $item[0], 'amount' => $item[1], 'tone' => $item[2]];
            }
        }
        // Nizo qarori (QA2-004): hal bo‘lgan nizo sahifadan yo‘qolgani uchun natija, summa va asos tarixda
        foreach ($order->disputes()->where('status', 'resolved')->whereIn('resolution', ['full_refund', 'release', 'partial', 'rejected'])->get() as $d) {
            $out[] = ['ts' => $d->resolved_at, 'at' => $this->moment($d->resolved_at), 'tone' => null,
                'text' => __('history.dispute_resolved.'.$d->resolution).' · '.$d->justification,
                'amount' => match ($d->resolution) {
                    'release' => $d->release_tiyin,
                    'rejected' => null,
                    default => $d->refund_tiyin,
                }];
        }
        usort($out, fn ($a, $b) => $b['ts'] <=> $a['ts']);

        return array_map(fn ($r) => array_diff_key($r, ['ts' => 1]), $out);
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
            'ruling' => $d->ruling ? ['decision' => $d->ruling['decision'], 'refund' => $d->ruling['refund'], 'justification' => $d->ruling['justification']] : null,
            'appealUntil' => $d->appeal_until ? $this->moment($d->appeal_until) : null,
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

    private function day(?CarbonInterface $d, bool $year = false): string
    {
        return Dates::day($d, $year);
    }

    private function moment(CarbonInterface $d): string
    {
        return Dates::moment($d);
    }
}
