<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Users\ModerationService;
use App\Domain\Users\UserNotifier;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\SupportTicket;
use App\Support\Phone;
use App\Support\StaffSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Murojaatlar navbati: ochiqlari yuqorida (eng eskisi birinchi), keyin javob berilganlari. */
class SupportController extends Controller
{
    public function index(Request $request): Response
    {
        $s = new StaffSearch($request);
        $page = SupportTicket::with('user', 'order')
            ->when($s->q !== '', fn ($b) => $b->where(fn ($w) => $w->whereHas('user', $s->user(...))
                ->orWhereHas('order', fn ($o) => $o->whereLike('number', $s->like))->tap($s->phone(...))))
            ->orderByRaw("case when status = 'open' then 0 else 1 end")->orderByRaw("case when status = 'open' then id end")->orderByDesc('id')
            ->simplePaginate(30)->withQueryString();

        return Inertia::render('Admin/Support', [
            'canAnonymize' => $request->user()->hasRole('admin'),
            'rows' => collect($page->items())->map(fn (SupportTicket $t) => [
                'id' => $t->id,
                'topic' => $t->topic,
                'body' => $t->body,
                'reply' => $t->reply,
                'phone' => Phone::format($t->phone),
                'user' => $t->user ? ['id' => $t->user->id, 'name' => $t->user->name] : null,
                'order' => $t->order ? ['id' => $t->order->id, 'number' => $t->order->number] : null,
                'date' => $t->created_at?->format('d.m.Y H:i'),
                'open' => $t->status === 'open',
            ]),
            'q' => $s->q,
            'prev' => $page->previousPageUrl(),
            'next' => $page->nextPageUrl(),
        ]);
    }

    /** O‘chirish so‘rovini bajarish: murojaatning o‘zi ham o‘chadi, iz audit jurnalida qoladi (SEC-23). */
    public function anonymize(Request $request, SupportTicket $ticket, ModerationService $moderation): RedirectResponse
    {
        abort_unless($ticket->topic === SupportTicket::DELETION && $ticket->status === 'open' && $ticket->user, 404);
        $moderation->anonymize($ticket->user, $request->user());

        return back()->with('status', __('admin.support.anonymized'));
    }

    public function reply(Request $request, SupportTicket $ticket, UserNotifier $notifier): RedirectResponse
    {
        $data = $request->validate(['reply' => ['required', 'string', 'min:2', 'max:2000']]);
        $done = DB::transaction(function () use ($request, $ticket, $data) {
            $row = SupportTicket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            if ($row->status !== 'open') {
                return false; // boshqa xodim javob berib bo‘lgan
            }
            $row->update(['status' => 'answered', 'reply' => $data['reply'], 'replied_by' => $request->user()->id, 'replied_at' => now()]);
            AuditLog::record('support.replied', $row);

            return true;
        });
        if (! $done) {
            return back()->with('error', __('admin.support.already'));
        }
        if ($ticket->user) {
            $notifier->notify($ticket->user, 'support_replied', ['url' => route('support')], smsFallback: true);
        }

        return back()->with('status', __('admin.support.done'));
    }
}
