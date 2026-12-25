<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Users\ModerationService;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\Seller;
use App\Models\User;
use App\Support\Dates;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Foydalanuvchilar: qidiruv, karta, bloklash (faqat admin) va ustani to‘xtatish (moderator ham) — FUNC-15, FUNC-19. */
class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $q = trim((string) $request->string('q')->limit(60, ''));
        $like = '%'.addcslashes($q, '%_\\').'%';
        $digits = preg_replace('/\D/', '', $q);
        $blocked = $request->boolean('bloklangan');

        $page = User::with('seller', 'roles')
            ->when($blocked, fn ($b) => $b->where(fn ($w) => $w->whereNotNull('blocked_at')->orWhereRelation('seller', 'status', 'suspended')))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w
                ->whereLike('name', $like)
                ->when(strlen($digits) >= 4, fn ($p) => $p->orWhereLike('phone', "%$digits%"))
                ->orWhereHas('seller', fn ($s) => $s->whereLike('brand_name', $like))))
            ->latest('id')->simplePaginate(30)->withQueryString();

        return Inertia::render('Admin/Users', [
            'q' => $q,
            'blocked' => $blocked,
            'rows' => collect($page->items())->map(fn (User $u) => $this->row($u)),
            'prev' => $page->previousPageUrl(),
            'next' => $page->nextPageUrl(),
        ]);
    }

    public function show(Request $request, User $user): Response
    {
        $user->load('seller', 'roles');
        $seller = $user->seller;

        return Inertia::render('Admin/User', [
            'user' => [
                ...$this->row($user),
                'telegram' => $user->telegram_chat_id !== null,
                'reason' => $user->blocked_reason,
                'sellerNote' => $seller?->status === 'suspended' ? $seller->review_note : null,
            ],
            'can' => [
                'block' => $request->user()->hasRole('admin') && ! $user->blocked_at && ! $user->hasAnyRole(['admin', 'moderator', 'measurer']),
                'unblock' => $request->user()->hasRole('admin') && $user->blocked_at !== null,
                'suspend' => $seller?->status === 'verified',
                'restore' => $seller?->status === 'suspended' && ! $user->blocked_at,
            ],
            'orders' => Order::where(fn ($w) => $w->where('buyer_id', $user->id)->when($seller, fn ($b) => $b->orWhere('seller_id', $seller->id)))
                ->latest('id')->limit(20)->get()->map(fn (Order $o) => [
                    'id' => $o->id, 'number' => $o->number, 'status' => $o->status, 'total' => $o->total_tiyin,
                    'as' => $o->buyer_id === $user->id ? 'buyer' : 'seller', 'date' => Dates::day($o->created_at),
                ]),
            'log' => AuditLog::where(fn ($w) => $w->where('subject_type', $user->getMorphClass())->where('subject_id', $user->id)->whereIn('event', ['user.blocked', 'user.unblocked']))
                ->when($seller, fn ($b) => $b->orWhere(fn ($w) => $w->where('subject_type', $seller->getMorphClass())->where('subject_id', $seller->id)->whereIn('event', ['seller.suspended', 'seller.restored'])))
                ->latest('id')->limit(20)->get()->map(fn (AuditLog $a) => ['id' => $a->id, 'event' => $a->event, 'reason' => $a->reason, 'at' => Dates::moment($a->created_at)]),
        ]);
    }

    public function block(Request $request, User $user, ModerationService $service): RedirectResponse
    {
        $service->block($user, $request->user(), $this->reason($request));

        return back()->with('status', __('moderation.blocked'));
    }

    public function unblock(Request $request, User $user, ModerationService $service): RedirectResponse
    {
        $service->unblock($user, $request->user());

        return back()->with('status', __('moderation.unblocked'));
    }

    public function suspend(Request $request, Seller $seller, ModerationService $service): RedirectResponse
    {
        $service->suspend($seller, $request->user(), $this->reason($request));

        return back()->with('status', __('moderation.suspended'));
    }

    public function restore(Request $request, Seller $seller, ModerationService $service): RedirectResponse
    {
        $service->restore($seller, $request->user());

        return back()->with('status', __('moderation.restored'));
    }

    private function reason(Request $request): string
    {
        return $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']])['reason'];
    }

    /** @return array<string, mixed> */
    private function row(User $u): array
    {
        return [
            'id' => $u->id,
            'name' => $u->name,
            'phone' => Phone::format($u->phone),
            'roles' => $u->getRoleNames(),
            'blocked' => $u->blocked_at !== null,
            'seller' => $u->seller ? ['id' => $u->seller->id, 'name' => $u->seller->brand_name, 'status' => $u->seller->status] : null,
            'since' => $u->created_at ? Dates::day($u->created_at, true) : null,
        ];
    }
}
