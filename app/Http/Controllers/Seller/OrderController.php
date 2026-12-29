<?php

namespace App\Http\Controllers\Seller;

use App\Domain\Orders\CuttingMapExporter;
use App\Domain\Orders\EscrowService;
use App\Domain\Orders\OrderTransitionException;
use App\Http\Controllers\Controller;
use App\Http\Presenters\SellerOrders;
use App\Models\AuditLog;
use App\Models\Order;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Sotuvchi kanbani va bosqichni yopish (PLAN §7.6). */
class OrderController extends Controller
{
    public function index(Request $request, SellerOrders $page): Response
    {
        return Inertia::render('Seller/Orders', $page->build(FeedController::seller($request), $request->integer('buyurtma') ?: null));
    }

    /** Bosqichni yopish: kamida 3 foto + dalolatnoma (PDF) + izoh → xaridor tasdig‘i. */
    public function submit(Request $request, Order $order, EscrowService $escrow): RedirectResponse
    {
        $this->own($request, $order);
        $data = $request->validate([
            'photos' => ['required', 'array', 'min:'.SellerOrders::MIN_PHOTOS, 'max:12'],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp,heic', 'max:10240'],
            'act' => ['required', 'file', 'mimes:pdf', 'max:10240'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        if (! in_array($order->status, ['production', 'installation'], true)) {
            return back()->withErrors(['order' => __('order.error.transition')]);
        }

        try {
            DB::transaction(function () use ($request, $order, $data, $escrow) {
                $stage = $order->stage($order->status);
                foreach ($data['photos'] as $photo) {
                    $stage->evidence()->create(['uploaded_by' => $request->user()->id, 'kind' => 'photo'])->addMedia($photo)->toMediaCollection('file');
                }
                $stage->evidence()->create(['uploaded_by' => $request->user()->id, 'kind' => 'act_pdf'])->addMedia($data['act'])->toMediaCollection('file');
                $escrow->submit($order, $request->user(), $data['note'] ?? null);
            });
        } catch (OrderTransitionException $e) {
            return back()->withErrors(['order' => __($e->key)]);
        }

        return to_route('seller.orders', ['buyurtma' => $order->id])->with('status', __('seller.orders.submitted'));
    }

    /** O‘lchovdan keyin smetani xaridorga yuborish (FUNC-118). */
    public function estimate(Request $request, Order $order, EscrowService $escrow): RedirectResponse
    {
        $this->own($request, $order);
        $data = $request->validate(['price' => ['required', 'integer', 'min:100000', 'max:2000000000'], 'note' => ['nullable', 'string', 'max:1000']]);
        try {
            // Forma butun so‘mda: tiyinli kelishilgan narx o‘zgarmagan bo‘lsa, aynan o‘zi qoladi
            $same = (int) $data['price'] === intdiv($order->total_tiyin, 100);
            $escrow->sendEstimate($order, $request->user(), $same ? $order->total_tiyin : Money::fromSom((int) $data['price']), $data['note'] ?? null);
        } catch (OrderTransitionException $e) {
            return back()->withErrors(['order' => __($e->key)]);
        }

        return back()->with('status', __('seller.orders.estimate_sent'));
    }

    /** Smeta bosqichida yangi jami narx (so‘mda) taklif qilish — xaridor qabul qilishi kerak (FUNC-09). */
    public function revise(Request $request, Order $order, EscrowService $escrow): RedirectResponse
    {
        $this->own($request, $order);
        $data = $request->validate(['price' => ['required', 'integer', 'min:100000', 'max:2000000000']]);
        try {
            $escrow->proposeRevision($order, $request->user(), Money::fromSom((int) $data['price']));
        } catch (OrderTransitionException $e) {
            return back()->withErrors(['order' => __($e->key)]);
        }

        return back()->with('status', __('seller.orders.revision_sent'));
    }

    public function ican(Request $request, Order $order, CuttingMapExporter $exporter): RedirectResponse
    {
        $this->own($request, $order);
        abort_unless($order->status === 'production' && ! app()->isProduction(), 404);
        AuditLog::record('order.ican_exported', $order, ['meta' => ['ref' => $exporter->export($order)]]);

        return back()->with('status', __('seller.orders.ican_sent'));
    }

    private function own(Request $request, Order $order): void
    {
        abort_unless($order->seller_id === FeedController::seller($request)->id, 404);
    }
}
