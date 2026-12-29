<?php

namespace App\Http\Controllers;

use App\Models\FurnitureType;
use App\Models\PriceEstimate;
use App\Services\Pricing\WardrobeCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CalculatorController extends Controller
{
    public const TYPE = 'shkaf-kupe';

    public function show(Request $request, WardrobeCalculator $calc, ?string $type = null): Response|RedirectResponse
    {
        // shortcut: formula faqat shkaf-kupe uchun chizilgan (PLAN ochiq savol 16) — boshqa turlar to‘g‘ridan-to‘g‘ri so‘rovga
        if ($type && $type !== self::TYPE) {
            abort_unless(FurnitureType::where('slug', $type)->exists(), 404);

            return to_route('requests.create', ['tur' => $type]);
        }

        $c = $calc->config();
        $clamp = fn (string $k, int $min, int $max, int $def) => min($max, max($min, $request->integer($k, $def)));

        return Inertia::render('Calculator', [
            'formula' => [
                'materials' => $c['material_per_m2'],
                'doorPrice' => $c['door_price'],
                'baseDepth' => $c['base_depth'],
                'lowBps' => $c['low_bps'],
                'highBps' => $c['high_bps'],
            ],
            'initial' => [
                'w' => $clamp('w', 1000, 4000, 2400),
                'h' => $clamp('h', 1800, 3000, 2600),
            ],
        ])->withViewData('description', __('calc.lead'));
    }

    public function store(Request $request, WardrobeCalculator $calc): RedirectResponse
    {
        $p = $request->validate($calc->rules());
        $range = $calc->estimate($p);

        $estimate = PriceEstimate::create([
            'user_id' => $request->user()?->id,
            'furniture_type_id' => FurnitureType::where('slug', self::TYPE)->value('id'),
            'params' => $p,
            'low_tiyin' => $range['low'],
            'high_tiyin' => $range['high'],
            'formula_version' => $calc->config()['version'],
        ]);
        $request->session()->put('estimate_id', $estimate->id);

        return to_route('requests.create');
    }
}
