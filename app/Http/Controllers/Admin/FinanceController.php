<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Ledger\LedgerEntry;
use App\Http\Controllers\Controller;
use App\Http\Presenters\AdminFinance;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinanceController extends Controller
{
    public function index(Request $request, AdminFinance $page): Response
    {
        return Inertia::render('Admin/Finance', $page->build((string) $request->query('davr', 'month')));
    }

    /** XLSX hisobot: daromad tarkibi, escrow taqsimoti, voronka va KPI (so‘mda, tiyin kasrda — yaxlitlanmaydi). */
    public function export(Request $request, AdminFinance $page): StreamedResponse
    {
        $data = $page->export((string) $request->query('davr', 'month'));
        AuditLog::record('finance.exported', null, ['meta' => ['period' => $data['period']]]);
        $name = 'UstaMebel_moliya_'.$data['period'].'_'.now()->format('Y-m-d').'.xlsx';

        return response()->streamDownload(function () use ($data) {
            $w = new Writer;
            $w->openToFile('php://output');
            [$from] = AdminFinance::range($data['period']);
            $w->addRow(Row::fromValues([__('admin.fin.period.'.$data['period'], [], 'uz'), $from->format('Y-m-d').' — '.now()->format('Y-m-d')]));
            $w->addRow(Row::fromValues([__('admin.fin.source', [], 'uz'), __('admin.fin.sum_som', [], 'uz')]));
            foreach ($data['revenue'] as $key => $tiyin) {
                $w->addRow(Row::fromValues([__("admin.fin.src.$key", [], 'uz'), $tiyin / 100]));
            }
            $w->addRow(Row::fromValues([__('admin.fin.total', [], 'uz'), array_sum($data['revenue']) / 100]));
            $w->addRow(Row::fromValues([]));
            $w->addRow(Row::fromValues([__('admin.fin.status', [], 'uz'), __('admin.fin.sum_som', [], 'uz'), __('admin.fin.orders', [], 'uz')]));
            foreach ($data['escrow']['buckets'] as $key => $b) {
                $w->addRow(Row::fromValues([__("admin.fin.bucket.$key", [], 'uz'), $b['amount'] / 100, $b['orders']]));
            }
            $w->addRow(Row::fromValues([]));
            $w->addRow(Row::fromValues([__('admin.fin.funnel.title', [], 'uz'), __('admin.fin.funnel.count', [], 'uz')]));
            foreach ($data['funnel'] as $key => $n) {
                $w->addRow(Row::fromValues([__("admin.fin.funnel.$key", [], 'uz'), $n]));
            }
            $w->addRow(Row::fromValues([]));
            $w->addRow(Row::fromValues([__('admin.fin.kpi.title', [], 'uz'), __('admin.fin.kpi.now', [], 'uz'), __('admin.fin.kpi.prev', [], 'uz')]));
            foreach ($data['kpi']['now'] as $key => $v) {
                $cell = fn (int|float|null $x) => $x !== null && in_array($key, ['turnover', 'avgOrder'], true) ? $x / 100 : $x;
                $w->addRow(Row::fromValues([__("admin.fin.kpi.$key", [], 'uz'), $cell($v), $cell($data['kpi']['prev'][$key])]));
            }
            $w->close();
        }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** Buxgalteriya (FUNC-20): sana oralig‘idagi ledger jurnali va har hisobning boshlang‘ich qoldig‘i, aylanmasi, yakuniy qoldig‘i. */
    public function journal(Request $request): StreamedResponse
    {
        $data = $request->validate(['dan' => ['required', 'date_format:Y-m-d'], 'gacha' => ['required', 'date_format:Y-m-d', 'after_or_equal:dan']]);
        $from = Carbon::parse($data['dan'])->startOfDay();
        $end = Carbon::parse($data['gacha'])->addDay()->startOfDay();
        AuditLog::record('finance.journal_exported', null, ['actor_id' => $request->user()->id, 'meta' => $data]);

        return response()->streamDownload(function () use ($from, $end) {
            $head = fn (string ...$keys) => Row::fromValues(array_map(fn (string $k) => __("admin.fin.journal.$k", [], 'uz'), $keys));
            $entries = fn () => LedgerEntry::query()->toBase()->join('ledger_accounts as a', 'a.id', '=', 'ledger_entries.ledger_account_id')->where('ledger_entries.created_at', '<', $end);

            $w = new Writer;
            $w->openToFile('php://output');
            $w->getCurrentSheet()->setName(__('admin.fin.journal.sheet', [], 'uz'));
            $w->addRow($head('date', 'tx', 'type', 'subject', 'account', 'debit', 'credit'));
            $rows = $entries()->join('ledger_transactions as t', 't.id', '=', 'ledger_entries.ledger_transaction_id')->where('ledger_entries.created_at', '>=', $from)
                ->select('ledger_entries.id', 'ledger_entries.created_at', 'ledger_entries.side', 'ledger_entries.amount_tiyin', 'a.code', 't.id as tx', 't.type', 't.subject_type', 't.subject_id')
                ->lazyById(1000, 'ledger_entries.id', 'id');
            foreach ($rows as $r) {
                $sum = $r->amount_tiyin / 100;
                $w->addRow(Row::fromValues([Carbon::parse($r->created_at)->format('Y-m-d H:i:s'), $r->tx, $r->type, $r->subject_type ? class_basename($r->subject_type).' #'.$r->subject_id : '', $r->code,
                    $r->side === 'debit' ? $sum : null, $r->side === 'credit' ? $sum : null]));
            }

            $w->addNewSheetAndMakeItCurrent()->setName(__('admin.fin.journal.balances', [], 'uz'));
            $w->addRow($head('account', 'normal', 'opening', 'debit', 'credit', 'closing'));
            $balances = $entries()->groupBy('a.code', 'a.normal_side')->orderBy('a.code')->select('a.code', 'a.normal_side')
                ->selectRaw('sum(case when ledger_entries.created_at < ? then (case when ledger_entries.side = a.normal_side then 1 else -1 end) * ledger_entries.amount_tiyin else 0 end) as opening', [$from])
                ->selectRaw("sum(case when ledger_entries.created_at >= ? and ledger_entries.side = 'debit' then ledger_entries.amount_tiyin else 0 end) as debit", [$from])
                ->selectRaw("sum(case when ledger_entries.created_at >= ? and ledger_entries.side = 'credit' then ledger_entries.amount_tiyin else 0 end) as credit", [$from]);
            foreach ($balances->cursor() as $b) {
                $turnover = $b->normal_side === 'debit' ? $b->debit - $b->credit : $b->credit - $b->debit;
                $w->addRow(Row::fromValues([$b->code, __('admin.fin.journal.'.$b->normal_side, [], 'uz'), $b->opening / 100, $b->debit / 100, $b->credit / 100, ($b->opening + $turnover) / 100]));
            }
            $w->close();
        }, "UstaMebel_jurnal_{$data['dan']}_{$data['gacha']}.xlsx", ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
