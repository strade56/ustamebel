<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Qo‘llab-quvvatlashga murojaat (FUNC-117): bitta savol — bitta javob. Mehmonda (kira olmayapti) user_id yo‘q, telefon bor. */
class SupportTicket extends Model
{
    public const TOPICS = ['login', 'payment', 'order', 'other'];

    /** Hisobni o‘chirish so‘rovi: faqat hisob sahifasidan (SEC-23). */
    public const DELETION = 'deletion';

    /** Kafolat murojaati moderatorga o‘tganda yaratiladi, formadan tanlanmaydi (FUNC-14). */
    public const WARRANTY = 'warranty';

    /** Bitta raqamdan bir vaqtdagi javobsiz murojaatlar. */
    public const MAX_OPEN = 5;

    protected $guarded = [];

    protected $casts = ['body' => 'encrypted', 'reply' => 'encrypted', 'replied_at' => 'datetime'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
