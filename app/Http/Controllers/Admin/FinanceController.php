<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Presenters\AdminFinance;
use App\Support\Money;
use Illuminate\Http\Request;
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

    /** XLSX hisobot: daromad tarkibi va escrow taqsimoti (so‘mda). */
    public function export(Request $request, AdminFinance $page): StreamedResponse
    {
        $data = $page->export((string) $request->query('davr', 'month'));
        $name = 'UstaMebel_moliya_'.$data['period'].'_'.now()->format('Y-m-d').'.xlsx';

        return response()->streamDownload(function () use ($data) {
            $w = new Writer;
            $w->openToFile('php://output');
            [$from] = AdminFinance::range($data['period']);
            $w->addRow(Row::fromValues([__('admin.fin.period.'.$data['period'], [], 'uz'), $from->format('Y-m-d').' — '.now()->format('Y-m-d')]));
            $w->addRow(Row::fromValues([__('admin.fin.source', [], 'uz'), __('admin.fin.sum_som', [], 'uz')]));
            foreach ($data['revenue'] as $key => $tiyin) {
                $w->addRow(Row::fromValues([__("admin.fin.src.$key", [], 'uz'), Money::toSom($tiyin)]));
            }
            $w->addRow(Row::fromValues([__('admin.fin.total', [], 'uz'), Money::toSom(array_sum($data['revenue']))]));
            $w->addRow(Row::fromValues([]));
            $w->addRow(Row::fromValues([__('admin.fin.status', [], 'uz'), __('admin.fin.sum_som', [], 'uz'), __('admin.fin.orders', [], 'uz')]));
            foreach ($data['escrow']['buckets'] as $key => $b) {
                $w->addRow(Row::fromValues([__("admin.fin.bucket.$key", [], 'uz'), Money::toSom($b['amount']), $b['orders']]));
            }
            $w->close();
        }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
