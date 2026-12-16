<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Faqat qo‘shiladi: yangilash va o‘chirish taqiqlangan. */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'audit_log';

    protected $guarded = [];

    protected $casts = ['meta' => 'array'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('audit_log is append-only'));
        static::deleting(fn () => throw new \LogicException('audit_log is append-only'));
    }

    /** @param  array<string, mixed>  $attrs */
    public static function record(string $event, ?Model $subject = null, array $attrs = []): self
    {
        return static::create([
            'actor_id' => auth()->id(),
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'event' => $event,
            'ip' => request()->ip(),
            ...$attrs,
        ]);
    }
}
