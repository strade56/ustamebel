<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Order;
use App\Models\SupportTicket;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Yordam: murojaat yuborish va javobni ko‘rish. Kira olmagan mehmon ham yozadi, unga xodim telefon qiladi. */
class SupportController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Support', [
            'topics' => SupportTicket::TOPICS,
            'orders' => $user ? $this->orders($user)->latest('id')->limit(50)->get(['id', 'number']) : [],
            'order' => $request->integer('buyurtma') ?: null,
            'tickets' => $user ? SupportTicket::where('user_id', $user->id)->latest('id')->limit(20)->get()->map(fn (SupportTicket $t) => [
                'id' => $t->id,
                'topic' => $t->topic,
                'body' => $t->body,
                'reply' => $t->reply,
                'date' => $t->created_at?->format('d.m.Y H:i'),
            ]) : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'topic' => ['required', Rule::in(SupportTicket::TOPICS)],
            'body' => ['required', 'string', 'min:10', 'max:2000'],
            'order_id' => ['nullable', 'integer'],
        ]);
        if (! empty($data['order_id']) && (! $user || ! $this->orders($user)->whereKey($data['order_id'])->exists())) {
            throw ValidationException::withMessages(['order_id' => __('support.error.order')]);
        }
        $phone = $user ? $user->phone : Phone::normalize($request->string('phone')->toString());
        if (! $phone) {
            throw ValidationException::withMessages(['phone' => __('auth.phone_invalid')]);
        }
        if (SupportTicket::where('phone', $phone)->where('status', 'open')->count() >= SupportTicket::MAX_OPEN) {
            throw ValidationException::withMessages(['body' => __('support.error.too_many')]);
        }

        $ticket = SupportTicket::create([...$data, 'user_id' => $user?->id, 'phone' => $phone]);
        AuditLog::record('support.created', $ticket, ['meta' => ['topic' => $ticket->topic]]);

        return back()->with('status', __($user ? 'support.sent' : 'support.sent_guest'));
    }

    /** @return Builder<Order> */
    private function orders(User $user): Builder
    {
        return Order::where(fn (Builder $q) => $q->where('buyer_id', $user->id)->orWhereRelation('seller', 'user_id', $user->id));
    }
}
