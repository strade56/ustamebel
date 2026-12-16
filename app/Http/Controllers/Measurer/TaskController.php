<?php

namespace App\Http\Controllers\Measurer;

use App\Domain\Orders\MeasurementService;
use App\Domain\Orders\OrderTransitionException;
use App\Http\Controllers\Controller;
use App\Http\Presenters\MeasurerTasks;
use App\Models\MeasurementReport;
use App\Models\Order;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/** O‘lchovchi PWA (PLAN §7.7): vazifalar, jadval, dalolatnoma yuborish. */
class TaskController extends Controller
{
    public function today(Request $request, MeasurerTasks $tasks): Response
    {
        return Inertia::render('Measurer/Tasks', $tasks->today($request->user()));
    }

    public function schedule(Request $request, MeasurerTasks $tasks): Response
    {
        return Inertia::render('Measurer/Schedule', ['days' => $tasks->schedule($request->user())]);
    }

    public function reports(Request $request, MeasurerTasks $tasks): Response
    {
        return Inertia::render('Measurer/Reports', ['reports' => $tasks->reports($request->user())]);
    }

    public function profile(Request $request): Response
    {
        $u = $request->user();

        return Inertia::render('Measurer/Profile', ['name' => $u->name, 'phone' => Phone::format($u->phone), 'initials' => $u->initials()]);
    }

    /** Dalolatnoma formasi; o‘lchamlar smeta kalkulyatoridagi taxminiy qiymat bilan to‘ldiriladi. */
    public function form(Request $request, Order $order): Response
    {
        $this->mine($request, $order);
        $order->load('request.furnitureType', 'request.estimate', 'buyer');
        $p = $order->request->estimate?->params;

        return Inertia::render('Measurer/Report', [
            'order' => [
                'id' => $order->id, 'number' => $order->number, 'buyer' => $order->buyer->name, 'type' => $order->request->furnitureType->localizedName(),
                'measured' => MeasurementReport::where('order_id', $order->id)->exists() || $order->status !== 'measuring',
            ],
            'defaults' => ['width' => $p['w'] ?? null, 'height' => $p['h'] ?? null, 'depth' => $p['d'] ?? null],
            'photos' => MeasurementReport::PHOTOS,
            'skewWarn' => MeasurementReport::SKEW_WARN_MM,
        ]);
    }

    /** JSON: offline navbatdan qayta yuborilganda ham xavfsiz (bor dalolatnoma uchun 200, yangisiga 201). */
    public function submit(Request $request, Order $order, MeasurementService $service): JsonResponse
    {
        $this->mine($request, $order);
        $photos = collect(MeasurementReport::PHOTOS)->mapWithKeys(fn (string $k) => ["photos.$k" => ['required', 'image', 'mimes:jpg,jpeg,png,webp,heic', 'max:10240']])->all();
        $data = $request->validate([
            'width_mm' => ['required', 'integer', 'between:200,12000'],
            'height_mm' => ['required', 'integer', 'between:200,4000'],
            'depth_mm' => ['required', 'integer', 'between:50,2000'],
            'wall_skew_mm' => ['required', 'integer', 'between:0,200'],
            'socket_height_mm' => ['required', 'integer', 'between:0,3000'],
            'plinth_mm' => ['required', 'integer', 'between:0,500'],
            'note' => ['nullable', 'string', 'max:1000'],
            'signer_name' => ['required', 'string', 'max:120'],
            'signed_at' => ['required', 'date', 'before_or_equal:+5 minutes'],
            'consent' => ['accepted'],
            'signature' => ['required', 'image', 'mimes:png', 'max:1024'],
            'photos' => ['required', 'array'],
            ...$photos,
        ]);

        try {
            [, $created] = $service->submit(
                $order,
                $request->user(),
                [...Arr::only($data, ['width_mm', 'height_mm', 'depth_mm', 'wall_skew_mm', 'socket_height_mm', 'plinth_mm', 'note', 'signer_name']), 'signed_at' => Carbon::parse($data['signed_at'])->setTimezone(config('app.timezone'))],
                Arr::only($data['photos'], MeasurementReport::PHOTOS),
                $data['signature'],
            );
        } catch (OrderTransitionException $e) {
            return response()->json(['message' => __($e->key)], 409);
        }

        return response()->json(['ok' => true], $created ? 201 : 200);
    }

    private function mine(Request $request, Order $order): void
    {
        abort_unless($order->measurer_id === $request->user()->id, 404);
    }
}
