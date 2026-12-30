<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Orders\DisputeService;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Plan;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Platforma sozlamalari: escrow ulushlari, tarif komissiyalari, lid narxlari. shortcut: kalkulyator formulasi tahriri keyin. */
class SettingsController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/Settings', [
            'split' => array_map(fn ($v) => $v / 100, Setting::get('escrow_split_bps', [3000, 5000, 2000])),
            'plans' => Plan::orderBy('price_tiyin')->get()->map(fn (Plan $p) => ['id' => $p->id, 'code' => $p->code, 'commission' => $p->commission_bps / 100]),
            'leads' => Setting::get('lead_price_matrix', []),
            'holidays' => array_map(fn (string $d) => Carbon::parse($d)->format('d.m.Y'), Setting::get('holidays', [])),
            'secondApproval' => intdiv((int) Setting::get('dispute_second_approval_tiyin', DisputeService::SECOND_APPROVAL_TIYIN), 100),
            'measurerFee' => intdiv((int) Setting::get('measurer_fee_tiyin', 0), 100),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'split' => ['required', 'array', 'size:3'],
            'split.*' => ['required', 'numeric', 'min:1', 'max:100'],
            'plans' => ['required', 'array'],
            'plans.*.id' => ['required', 'integer', 'exists:plans,id'],
            'plans.*.commission' => ['required', 'numeric', 'min:0', 'max:30'],
            'second_approval' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'measurer_fee' => ['sometimes', 'required', 'integer', 'min:0', 'max:10000000'],
            'holidays' => ['sometimes', 'array', 'max:60'],
            'holidays.*' => ['date_format:d.m.Y'],
            'leads' => ['required', 'array', 'min:1'],
            'leads.*.max_budget' => ['nullable', 'integer', 'min:1'],
            'leads.*.price' => ['required', 'integer', 'min:1', 'max:1000000'],
        ], ['holidays.*.date_format' => __('admin.settings.holidays_error')]);
        $bps = array_map(fn ($v) => (int) round($v * 100), $data['split']);
        if (array_sum($bps) !== 10_000) {
            return back()->withErrors(['split' => __('admin.settings.split_sum')]);
        }
        DB::transaction(function () use ($data, $bps) {
            Setting::put('escrow_split_bps', $bps);
            Setting::put('dispute_second_approval_tiyin', (int) $data['second_approval'] * 100);
            if (isset($data['measurer_fee'])) {
                Setting::put('measurer_fee_tiyin', (int) $data['measurer_fee'] * 100);
            }
            if (isset($data['holidays'])) {
                Setting::put('holidays', array_map(fn (string $d) => Carbon::createFromFormat('d.m.Y', $d)->toDateString(), $data['holidays']));
            }
            Setting::put('lead_price_matrix', array_map(fn ($r) => ['max_budget' => $r['max_budget'] ?? null, 'price' => (int) $r['price']], array_values($data['leads'])));
            $before = Plan::pluck('commission_bps', 'id');
            foreach ($data['plans'] as $p) {
                Plan::whereKey($p['id'])->update(['commission_bps' => (int) round($p['commission'] * 100)]);
            }
            AuditLog::record('settings.plans_updated', null, ['meta' => ['from' => $before, 'to' => Plan::pluck('commission_bps', 'id')]]);
        });

        return back()->with('status', __('admin.settings.saved'));
    }
}
