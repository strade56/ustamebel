<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Review;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Usta o‘z sharhiga bitta ommaviy javob yozadi (keyin tahrirlashi yoki o‘chirishi mumkin). */
class ReviewReplyController extends Controller
{
    public function update(Request $request, Review $review): RedirectResponse
    {
        abort_unless($review->seller_id === FeedController::seller($request)->id, 404);
        $data = $request->validate(['reply' => ['required', 'string', 'min:2', 'max:1000']]);
        $review->update(['reply' => $data['reply'], 'replied_at' => now()]);
        AuditLog::record('review.replied', $review);

        return back();
    }

    public function destroy(Request $request, Review $review): RedirectResponse
    {
        abort_unless($review->seller_id === FeedController::seller($request)->id, 404);
        $review->update(['reply' => null, 'replied_at' => null]);

        return back();
    }
}
