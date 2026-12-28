<?php

namespace App\Domain\Reviews;

use App\Domain\Orders\OrderNotifier;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\Review;
use App\Models\User;
use App\Support\ImageScrub;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ReviewService
{
    public function __construct(private OrderNotifier $notifier) {}

    /**
     * @param  array{rating: int, quality?: ?int, deadline?: ?int, communication?: ?int, cleanliness?: ?int, tags?: ?array<int, string>, body?: ?string, anonymous?: bool}  $data
     * @param  list<UploadedFile>  $photos
     */
    public function create(Order $order, User $buyer, array $data, array $photos = []): Review
    {
        if ($order->buyer_id !== $buyer->id || $order->status !== 'closed') {
            throw ValidationException::withMessages(['review' => __('review.not_allowed')]);
        }

        return DB::transaction(function () use ($order, $buyer, $data, $photos) {
            if (Review::withoutGlobalScope('visible')->where('order_id', $order->id)->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['review' => __('review.already')]);
            }
            $review = Review::create([
                ...$data,
                'tags' => array_values($data['tags'] ?? []),
                'anonymous' => (bool) ($data['anonymous'] ?? false),
                'order_id' => $order->id,
                'seller_id' => $order->seller_id,
                'buyer_id' => $buyer->id,
            ]);
            foreach ($photos as $photo) {
                // sharh rasmlari ommaviy: metama’lumotsiz saqlanadi
                [$clean, $ext] = ImageScrub::clean($photo);
                $review->addMedia($clean)->usingFileName(Str::random(20).'.'.$ext)->toMediaCollection('photos');
            }
            $this->recalculate($order->seller_id);
            AuditLog::record('review.created', $review, ['meta' => ['order' => $order->id, 'rating' => $review->rating]]);
            $this->notifier->send($order->seller->user, $order, 'reviewed', ['rating' => (string) $review->rating]);

            return $review;
        });
    }

    /** Moderator qoidabuzar sharhni yashiradi yoki qaytaradi; reyting qayta hisoblanadi (FUNC-17). */
    public function setHidden(Review $review, bool $hidden): void
    {
        DB::transaction(function () use ($review, $hidden) {
            $review->update(['hidden_at' => $hidden ? now() : null]);
            $this->recalculate($review->seller_id);
            AuditLog::record($hidden ? 'review.hidden' : 'review.restored', $review);
        });
    }

    /** Usta reytingi = umumiy baholarning o‘rtachasi (2 xona), soni = sharhlar soni. */
    public function recalculate(int $sellerId): void
    {
        $row = Review::where('seller_id', $sellerId)->selectRaw('count(*) as c, avg(rating) as a')->first();
        DB::table('sellers')->where('id', $sellerId)->update([
            'rating_avg' => round((float) ($row->a ?? 0), 2),
            'rating_count' => (int) ($row->c ?? 0),
        ]);
    }
}
