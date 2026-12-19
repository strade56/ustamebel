<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Provayder callback tarixi (ARCH-21): faqat qo‘shiladi; imzo va sirlar yozilmaydi. */
class WebhookLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['provider', 'method', 'request', 'response', 'status', 'ip'];

    protected $casts = ['request' => 'array', 'response' => 'array'];

    /** @param array<string, mixed> $request */
    public static function record(string $provider, ?string $method, array $request, mixed $response, string $status): void
    {
        try {
            static::create([
                'provider' => $provider, 'method' => $method,
                'request' => array_diff_key($request, ['sign_string' => 1]),
                'response' => is_array($response) ? $response : ['value' => $response],
                'status' => $status, 'ip' => request()->ip(),
            ]);
        } catch (\Throwable $e) {
            report($e); // jurnal xatosi callback javobini buzmasin
        }
    }
}
