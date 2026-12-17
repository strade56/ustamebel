<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\SellerQuestion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class QuestionController extends Controller
{
    public function answer(Request $request, SellerQuestion $question): RedirectResponse
    {
        $this->own($request, $question);
        $data = $request->validate(['answer' => ['required', 'string', 'min:2', 'max:1000']]);
        $question->update(['answer' => $data['answer'], 'answered_at' => now()]);

        return back();
    }

    public function destroy(Request $request, SellerQuestion $question): RedirectResponse
    {
        $this->own($request, $question);
        $question->delete();

        return back();
    }

    private function own(Request $request, SellerQuestion $question): void
    {
        abort_unless($question->seller_id === FeedController::seller($request)->id, 404);
    }
}
