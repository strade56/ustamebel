<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/** Provayder callback tarixi (ARCH-21): o‘zgartirilmaydi, imzo va sirlar yozilmaydi. Eskilarini model:prune o‘chiradi. */
class WebhookLog extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    protected $fillable = ['provider', 'method', 'request', 'response', 'status', 'ip'];

    protected $casts = ['request' => 'array', 'response' => 'array'];

    /**
     * Rad etilgan so‘rovlar 30 kun, qolganlari bir yil saqlanadi. Yangiroq qatorni o‘chirishni baza triggeri ham taqiqlaydi.
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return static::where(fn (Builder $q) => $q->where('status', 'error')->where('created_at', '<', now()->subDays(30)))
            ->orWhere('created_at', '<', now()->subDays(365));
    }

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
