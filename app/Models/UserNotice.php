<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Foydalanuvchining saytdagi bildirishnomasi (FUNC-24): Telegram ulanmagan bo‘lsa ham ko‘rinadi. Matn o‘qilayotganda tarjima qilinadi. */
class UserNotice extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['params' => 'array', 'read_at' => 'datetime', 'created_at' => 'datetime'];

    /**
     * Xabar matni SMS bilan bir xil, lekin havolasiz va "UstaMebel:" siz: havola alohida beriladi.
     *
     * @return array{id: string, text: string, url: string|null, date: string, unread: bool}
     */
    public function present(): array
    {
        $params = $this->params ?? [];
        $text = rtrim(__($this->kind, [...$params, 'url' => '']), ' :');

        return [
            'id' => "u{$this->id}",
            'text' => str_starts_with($this->kind, 'notify.') ? Str::after($text, ': ') : $text,
            // Faqat yo‘l: APP_URL o‘zgarsa ham havola ishlaydi
            'url' => isset($params['url']) ? Str::after($params['url'], url('/')) : null,
            'date' => $this->created_at->format('d.m.Y H:i'),
            'unread' => $this->read_at === null,
        ];
    }
}
