<?php

namespace App\Http\Controllers;

use App\Domain\Orders\DisputeService;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\OrderTransitionException;
use App\Models\Dispute;
use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** "Muammo bor": nizo ochish, dalil qo‘shish, kelishib yopish. */
class DisputeController extends Controller
{
    /** Foto ≤ 10 MB, video ≤ 50 MB (PLAN §4). */
    private const FILE_RULES = ['file', 'mimes:jpg,jpeg,png,webp,heic,mp4,mov', 'max:51200'];

    public function __construct(private DisputeService $disputes) {}

    public function create(Request $request, Order $order): Response
    {
        $this->party($request, $order);
        abort_unless(isset(OrderStateMachine::TRANSITIONS[$order->status]['disputed']), 404);

        return Inertia::render('Orders/Dispute', [
            'order' => ['id' => $order->id, 'number' => $order->number, 'stage' => __('order.status.'.$order->status)],
            'reasons' => Dispute::REASONS,
        ]);
    }

    public function store(Request $request, Order $order): RedirectResponse
    {
        $this->party($request, $order);
        $data = $request->validate([
            'reasons' => ['required', 'array', 'min:1'],
            'reasons.*' => [Rule::in(Dispute::REASONS)],
            'description' => ['required', 'string', 'min:10', 'max:2000'],
            'files' => ['array', 'max:6'],
            'files.*' => self::FILE_RULES,
        ]);
        $this->photoLimit($request);

        try {
            $this->disputes->open($order, $request->user(), array_values(array_unique($data['reasons'])), $data['description'], $request->file('files', []));
        } catch (OrderTransitionException $e) {
            return back()->withErrors(['dispute' => __($e->key)]);
        }

        return to_route('orders.show', $order)->with('status', __('dispute.opened'));
    }

    public function evidence(Request $request, Dispute $dispute): RedirectResponse
    {
        $this->party($request, $dispute->order);
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:2000', 'required_without:files'],
            'files' => ['array', 'max:6'],
            'files.*' => self::FILE_RULES,
        ]);
        $this->photoLimit($request);

        try {
            $this->disputes->addEvidence($dispute, $request->user(), $data['body'] ?? null, $request->file('files', []));
        } catch (OrderTransitionException $e) {
            return back()->withErrors(['dispute' => __($e->key)]);
        }

        return to_route('orders.show', $dispute->order_id)->with('status', __('dispute.evidence_added'));
    }

    public function appeal(Request $request, Dispute $dispute): RedirectResponse
    {
        $this->party($request, $dispute->order);
        $data = $request->validate([
            'body' => ['required', 'string', 'min:10', 'max:2000'],
            'files' => ['array', 'max:6'],
            'files.*' => self::FILE_RULES,
        ]);
        $this->photoLimit($request);

        try {
            $this->disputes->appeal($dispute, $request->user(), $data['body'], $request->file('files', []));
        } catch (OrderTransitionException $e) {
            return back()->withErrors(['dispute' => __($e->key)]);
        }

        return to_route('orders.show', $dispute->order_id)->with('status', __('dispute.appealed'));
    }

    public function withdraw(Request $request, Dispute $dispute): RedirectResponse
    {
        $this->party($request, $dispute->order);
        try {
            $this->disputes->withdraw($dispute, $request->user());
        } catch (OrderTransitionException $e) {
            return back()->withErrors(['dispute' => __($e->key)]);
        }

        return to_route('orders.show', $dispute->order_id)->with('status', __('dispute.withdrawn'));
    }

    private function party(Request $request, Order $order): void
    {
        $roles = app(OrderStateMachine::class)->roles($order, $request->user());
        abort_unless(array_intersect($roles, ['buyer', 'seller']) !== [], 404);
    }

    /** Rasm 10 MB dan oshmasin (video uchun 50 MB umumiy qoidada). */
    private function photoLimit(Request $request): void
    {
        foreach ($request->file('files', []) as $i => $file) {
            if (str_starts_with((string) $file->getMimeType(), 'image/') && $file->getSize() > 10 * 1024 * 1024) {
                throw ValidationException::withMessages(["files.$i" => __('validation.max.file', ['attribute' => __('dispute.file'), 'max' => 10240])]);
            }
        }
    }
}
