<?php

namespace App\Http\Controllers;

use App\Domain\Sellers\SellerNotifier;
use App\Models\Seller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MasterQuestionController extends Controller
{
    public function __construct(private SellerNotifier $notifier) {}

    public function __invoke(Request $request, Seller $seller): RedirectResponse
    {
        abort_unless($seller->isVerified(), 404);
        $user = $request->user();
        if ($seller->user_id === $user->id) {
            throw ValidationException::withMessages(['body' => __('question.own')]);
        }
        $data = $request->validate(['body' => ['required', 'string', 'min:5', 'max:500']]);
        // javobsiz savollar to‘planib ketmasin
        if ($seller->questions()->where('asker_id', $user->id)->whereNull('answered_at')->count() >= 3) {
            throw ValidationException::withMessages(['body' => __('question.limit')]);
        }
        $seller->questions()->create([...$data, 'asker_id' => $user->id]);
        $this->notifier->notify($seller, 'question', ['text' => Str::limit($data['body'], 80)]);

        return back()->with('status', __('question.sent'));
    }
}
