<?php

namespace App\Http\Presenters;

use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\LedgerAccount;
use App\Domain\Ledger\LedgerEntry;
use App\Models\Lead;
use App\Models\Order;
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
            'avgCommissionBps' => (int) round((float) Order::whereNotIn('status', ['cancelled'])->avg('commission_bps')),
            'leadsSold' => Lead::where('created_at', '>=', $from)->count(),
            'plans' => ['pro' => (int) ($plans['pro'] ?? 0), 'standard' => (int) ($plans['standard'] ?? 0)],
            'rows' => collect(array_keys(self::SOURCES))->map(fn (string $k) => [
                'key' => $k, 'amount' => $cur[$k], 'share' => $total > 0 ? round($cur[$k] * 100 / $total, 1) : 0.0,
                'change' => $prev[$k] > 0 ? (int) round(($cur[$k] - $prev[$k]) * 100 / $prev[$k]) : null,
            ]),
            'totalChange' => array_sum($prev) > 0 ? (int) round(($total - array_sum($prev)) * 100 / array_sum($prev)) : null,
            'months' => $this->months(),
        ];
    }

    /**
     * Eksport: manba bo‘yicha daromad va escrow guruhlari.
     *
     * @return array{revenue: array<string, int>, escrow: array{balance: int, active: int, buckets: array<string, array{amount: int, orders: int}>}, period: string}
     */
    public function export(string $period): array
    {
        $data = $this->build($period);

        return ['revenue' => $data['revenue'], 'escrow' => $data['escrow'], 'period' => $data['period']];
    }

    /** @return array<string, int> */
    public function revenue(Carbon $from, Carbon $to): array
    {
        $sums = LedgerEntry::query()->join('ledger_accounts', 'ledger_accounts.id', '=', 'ledger_entries.ledger_account_id')
            ->whereIn('ledger_accounts.code', array_values(self::SOURCES))->where('ledger_entries.side', Ledger::CREDIT)
            ->where('ledger_entries.created_at', '>=', $from)->where('ledger_entries.created_at', '<', $to)
            ->selectRaw('ledger_accounts.code as code, sum(ledger_entries.amount_tiyin) as s')->groupBy('ledger_accounts.code')->pluck('s', 'code');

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
            'active' => Order::whereNotIn('status', ['closed', 'cancelled'])->count(),
            'buckets' => $buckets,
        ];
    }

    /**
     * Oxirgi 6 oy daromadi. shortcut: yozuvlar xotirada oylarga bo‘linadi; hajm oshganda SQL agregat.
     *
     * @return list<array{label: string, amount: int}>
     */
    private function months(): array
    {
        $start = now()->startOfMonth()->subMonths(5);
        $entries = LedgerEntry::query()->join('ledger_accounts', 'ledger_accounts.id', '=', 'ledger_entries.ledger_account_id')
            ->whereIn('ledger_accounts.code', array_values(self::SOURCES))->where('ledger_entries.side', Ledger::CREDIT)
            ->where('ledger_entries.created_at', '>=', $start)->get(['ledger_entries.amount_tiyin', 'ledger_entries.created_at']);
        $out = [];
        for ($i = 0; $i < 6; $i++) {
            $m = $start->copy()->addMonths($i);
            $out[] = [
                'label' => (string) $m->month,
                'amount' => (int) $entries->filter(fn ($e) => Carbon::parse($e->created_at)->between($m, $m->copy()->endOfMonth()))->sum('amount_tiyin'),
            ];
        }

        return $out;
    }
}
