<?php

namespace App\Http\Presenters;

use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\LedgerAccount;
use App\Domain\Ledger\LedgerEntry;
use App\Models\Lead;
use App\Models\MeasurementReport;
use App\Models\Offer;
use App\Models\Order;
use App\Models\ServiceRequest;
use App\Models\Subscription;
use App\Support\Dates;
use Illuminate\Support\Carbon;

/** Admin-moliya: platforma daromadi (komissiya + obuna + lid) va escrow taqsimoti. Manba — ledger. */
class AdminFinance
{
    public const PERIODS = ['week', 'month', 'quarter', 'year'];

    public const SOURCES = ['commission' => Ledger::COMMISSION, 'subscriptions' => 'platform:subscriptions', 'leads' => 'platform:leads'];

    /** escrow holati → guruh */
    private const BUCKETS = [
        'awaiting_advance' => 'advance', 'measuring' => 'advance', 'estimate_approval' => 'advance',
        'production' => 'production', 'installation' => 'install', 'acceptance' => 'install', 'disputed' => 'disputed',
    ];

    /** @return array{0: Carbon, 1: Carbon} */
    public static function range(string $period): array
    {
        $now = now();
        $from = match ($period) {
            'week' => $now->copy()->startOfWeek(),
            'quarter' => $now->copy()->startOfQuarter(),
            'year' => $now->copy()->startOfYear(),
            default => $now->copy()->startOfMonth(),
        };

        return [$from, $now->copy()->addSecond()]; // yozuvlar shu soniyada yaratilgan bo‘lishi mumkin
    }

    /** @return array<string, mixed> */
    public function build(string $period): array
    {
        $period = in_array($period, self::PERIODS, true) ? $period : 'month';
        [$from, $to] = self::range($period);
        $prevFrom = $from->copy()->sub($from->diff($to));
        $cur = $this->revenue($from, $to);
        $prev = $this->revenue($prevFrom, $from);
        $total = array_sum($cur);
        $escrow = $this->escrow();
        $plans = Subscription::where('status', 'active')->with('plan')->get()->countBy(fn (Subscription $s) => $s->plan->code);

        return [
            'period' => $period,
            'asOf' => Dates::day(now()),
            'escrow' => $escrow,
            'revenue' => $cur,
            'total' => $total,
            'avgCommissionBps' => (int) round((float) (Order::whereNotIn('status', ['cancelled'])->where('created_at', '>=', $from)->avg('commission_bps') ?? Order::whereNotIn('status', ['cancelled'])->avg('commission_bps'))),
            'leadsSold' => Lead::whereNull('refunded_at')->where('created_at', '>=', $from)->count(),
            'plans' => ['pro' => (int) ($plans['pro'] ?? 0), 'standard' => (int) ($plans['standard'] ?? 0)],
            'rows' => collect(array_keys(self::SOURCES))->map(fn (string $k) => [
                'key' => $k, 'amount' => $cur[$k], 'share' => $total > 0 ? round($cur[$k] * 100 / $total, 1) : 0.0,
                'change' => $prev[$k] > 0 ? (int) round(($cur[$k] - $prev[$k]) * 100 / $prev[$k]) : null,
            ]),
            'totalChange' => array_sum($prev) > 0 ? (int) round(($total - array_sum($prev)) * 100 / array_sum($prev)) : null,
            'months' => $this->months(),
            'funnel' => $this->funnel($from, $to),
            'kpi' => ['now' => $this->kpi($from, $to), 'prev' => $this->kpi($prevFrom, $from)],
            'measurers' => $this->measurers(),
        ];
    }

    /**
     * O‘lchovchilarga to‘lanadigan haq: shu oy va o‘tgan oy (pul tizimdan tashqarida to‘lanadi, FUNC-10).
     * Oy — serverga kelgan vaqt bo‘yicha: kechikkan offline dalolatnoma yopilgan oyni o‘zgartirmaydi. Qayta o‘lchash alohida sanaladi.
     *
     * @return list<array{name: string, now: array{count: int, amount: int}, prev: array{count: int, amount: int}}>
     */
    private function measurers(): array
    {
        $month = now()->startOfMonth();

        return MeasurementReport::withoutGlobalScope('current')->toBase()->join('users', 'users.id', '=', 'measurement_reports.measurer_id')
            ->where('measurement_reports.created_at', '>=', $month->copy()->subMonth())
            ->groupBy('users.id', 'users.name', 'users.phone')->orderBy('users.id')->select('users.name', 'users.phone')
            ->selectRaw('sum(case when measurement_reports.created_at >= ? then 1 else 0 end) as now_count', [$month])
            ->selectRaw('sum(case when measurement_reports.created_at >= ? then fee_tiyin else 0 end) as now_amount', [$month])
            ->selectRaw('count(*) as all_count, sum(fee_tiyin) as all_amount')->get()
            ->map(fn ($r) => [
                'name' => $r->name ?: (string) $r->phone,
                'now' => ['count' => (int) $r->now_count, 'amount' => (int) $r->now_amount],
                'prev' => ['count' => $r->all_count - $r->now_count, 'amount' => $r->all_amount - $r->now_amount],
            ])->all();
    }

    /**
     * Eksport: manba bo‘yicha daromad, escrow guruhlari, voronka va KPI.
     *
     * @return array{revenue: array<string, int>, escrow: array{balance: int, active: int, buckets: array<string, array{amount: int, orders: int}>}, funnel: array<string, int>, kpi: array{now: array<string, int|float|null>, prev: array<string, int|float|null>}, period: string}
     */
    public function export(string $period): array
    {
        $data = $this->build($period);

        return ['revenue' => $data['revenue'], 'escrow' => $data['escrow'], 'funnel' => $data['funnel'], 'kpi' => $data['kpi'], 'period' => $data['period']];
    }

    /**
     * Voronka (COMP-17): shu davrda yaratilgan so‘rovlardan nechtasi bugungacha har qadamga yetgan.
     *
     * @return array<string, int>
     */
    public function funnel(Carbon $from, Carbon $to): array
    {
        $requests = fn () => ServiceRequest::where('created_at', '>=', $from)->where('created_at', '<', $to);

        return [
            'requests' => $requests()->count(),
            'offered' => $requests()->whereHas('offers')->count(),
            'selected' => $requests()->whereIn('id', Order::select('request_id'))->count(),
            'paid' => $requests()->whereIn('id', Order::select('request_id')->whereHas('stages', fn ($q) => $q->where('code', 'advance')->whereNotNull('funded_at')))->count(),
            'closed' => $requests()->whereIn('id', Order::select('request_id')->where('status', 'closed'))->count(),
        ];
    }

    /**
     * KPI (FUNC-20). Yopilganlar — yopilgan sanasi, bekor va nizo ulushi — shu davrda ochilgan buyurtmalar bo‘yicha.
     *
     * @return array{closed: int, turnover: int, avgOrder: int|null, firstOfferHours: float|null, cancelledPct: float|null, disputedPct: float|null}
     */
    public function kpi(Carbon $from, Carbon $to): array
    {
        $closed = Order::where('status', 'closed')->where('closed_at', '>=', $from)->where('closed_at', '<', $to);
        $count = $closed->count();
        $turnover = (int) $closed->sum('total_tiyin');
        $opened = fn () => Order::where('created_at', '>=', $from)->where('created_at', '<', $to);
        $all = $opened()->count();
        $pct = fn (int $n) => $all > 0 ? round($n * 100 / $all, 1) : null;
        $wait = Offer::query()->toBase()->join('requests', 'requests.id', '=', 'offers.request_id')
            ->where('requests.created_at', '>=', $from)->where('requests.created_at', '<', $to)
            ->groupBy('requests.id', 'requests.created_at')->selectRaw('requests.created_at as asked, min(offers.created_at) as answered')->get()
            ->avg(fn ($r) => Carbon::parse($r->asked)->diffInHours(Carbon::parse($r->answered)));

        return [
            'closed' => $count,
            'turnover' => $turnover,
            'avgOrder' => $count > 0 ? intdiv($turnover, $count) : null,
            'firstOfferHours' => $wait === null ? null : round($wait, 1),
            'cancelledPct' => $pct($opened()->where('status', 'cancelled')->count()),
            'disputedPct' => $pct($opened()->whereHas('disputes')->count()),
        ];
    }

    /** @return array<string, int> */
    public function revenue(Carbon $from, Carbon $to): array
    {
        $sums = LedgerEntry::query()->join('ledger_accounts', 'ledger_accounts.id', '=', 'ledger_entries.ledger_account_id')
            ->whereIn('ledger_accounts.code', array_values(self::SOURCES)) // debet — qaytarilgan lid (COMP-12)
            ->where('ledger_entries.created_at', '>=', $from)->where('ledger_entries.created_at', '<', $to)
            ->selectRaw("ledger_accounts.code as code, sum(case when ledger_entries.side = 'credit' then ledger_entries.amount_tiyin else -ledger_entries.amount_tiyin end) as s")
            ->groupBy('ledger_accounts.code')->pluck('s', 'code');

        return array_map(fn (string $code) => (int) ($sums[$code] ?? 0), self::SOURCES);
    }

    /** @return array{balance: int, active: int, buckets: array<string, array{amount: int, orders: int}>} */
    private function escrow(): array
    {
        $accounts = LedgerAccount::where('code', 'like', 'escrow:order:%')->where('balance_tiyin', '>', 0)->pluck('balance_tiyin', 'code');
        $byId = $accounts->mapWithKeys(fn ($b, $code) => [(int) substr($code, strlen('escrow:order:')) => (int) $b]);
        $statuses = Order::whereIn('id', $byId->keys())->pluck('status', 'id');
        $buckets = array_fill_keys(array_unique(array_values(self::BUCKETS)), ['amount' => 0, 'orders' => 0]);
        foreach ($byId as $id => $amount) {
            $key = self::BUCKETS[$statuses[$id] ?? ''] ?? null;
            if ($key) {
                $buckets[$key] = ['amount' => $buckets[$key]['amount'] + $amount, 'orders' => $buckets[$key]['orders'] + 1];
            }
        }

        return [
            'balance' => (int) $byId->sum(),
            'active' => $byId->count(), // escrowda puli bor buyurtmalar (QA2-011)
            'buckets' => $buckets,
        ];
    }

    /**
     * Oxirgi 6 oy daromadi: har oy uchun ledger'dan SQL yig‘indi (6 ta kichik so‘rov).
     *
     * @return list<array{label: string, amount: int}>
     */
    private function months(): array
    {
        $start = now()->startOfMonth()->subMonths(5);
        $out = [];
        for ($i = 0; $i < 6; $i++) {
            $m = $start->copy()->addMonths($i);
            $out[] = ['label' => (string) $m->month, 'amount' => array_sum($this->revenue($m, $m->copy()->addMonth()))];
        }

        return $out;
    }
}
