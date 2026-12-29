<?php

namespace App\Http\Controllers\Webhooks;

use App\Domain\Orders\EscrowService;
use App\Domain\Payments\ClickGateway;
use App\Domain\Payments\PaymentService;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\ProviderTransaction;
use App\Models\WebhookLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Click SHOP API: Prepare (action=0) va Complete (action=1), docs.click.uz.
 * sign_string = md5(click_trans_id + service_id + SECRET_KEY + merchant_trans_id [+ merchant_prepare_id] + amount + action + sign_time),
 * qiymatlar POST’da qanday kelgan bo‘lsa, shunday. Summa so‘mda ("2580000.00"). merchant_trans_id = payments.id.
 */
class ClickController extends Controller
{
    private const NOTES = [
        0 => 'Success', -1 => 'SIGN CHECK FAILED!', -2 => 'Incorrect parameter amount', -3 => 'Action not found',
        -4 => 'Already paid', -5 => 'Order does not exist', -6 => 'Transaction does not exist',
        -7 => 'Failed to update user', -8 => 'Error in request from click', -9 => 'Transaction cancelled',
    ];

    public function __construct(private PaymentService $payments, private EscrowService $escrow) {}

    public function prepare(Request $request): JsonResponse
    {
        $in = $request->all();

        $error = $this->guard(function () use ($in, &$tx) {
            return DB::transaction(function () use ($in, &$tx) {
                if (! $this->signed($in, false)) {
                    return -1;
                }
                if ((string) ($in['action'] ?? '') !== '0') {
                    return -3;
                }
                $payment = Payment::where('provider', 'click')->lockForUpdate()->find(self::id($in['merchant_trans_id'] ?? null));
                if (! $payment) {
                    return -5;
                }
                if ($payment->status === 'paid') {
                    return -4;
                }
                if (! $this->payments->acceptsFunds($payment)) {
                    return -9;
                }
                if (ClickGateway::tiyin((string) ($in['amount'] ?? '')) !== $payment->amount_tiyin) {
                    return -2;
                }
                $tx = ProviderTransaction::firstOrCreate(
                    ['provider' => 'click', 'external_id' => (string) $in['click_trans_id']],
                    ['payment_id' => $payment->id, 'method' => 'prepare', 'state' => 1],
                );
                $payment->forceFill(['status' => 'pending'])->save();

                return 0;
            });
        });

        return $this->reply($in, $error, ['merchant_prepare_id' => isset($tx) ? $tx->id : null]);
    }

    public function complete(Request $request): JsonResponse
    {
        $in = $request->all();

        $error = $this->guard(function () use ($in, &$tx) {
            return DB::transaction(function () use ($in, &$tx) {
                if (! $this->signed($in, true)) {
                    return -1;
                }
                if ((string) ($in['action'] ?? '') !== '1') {
                    return -3;
                }
                $payment = Payment::where('provider', 'click')->lockForUpdate()->find(self::id($in['merchant_trans_id'] ?? null));
                if (! $payment) {
                    return -5;
                }
                $tx = ProviderTransaction::where('provider', 'click')->where('external_id', (string) ($in['click_trans_id'] ?? ''))
                    ->whereKey($in['merchant_prepare_id'] ?? null)->where('payment_id', $payment->id)->lockForUpdate()->first();
                if (! $tx) {
                    return -6;
                }
                if ($payment->status === 'paid') {
                    return -4;
                }
                if ($tx->state === -1) {
                    return -9;
                }
                if (ClickGateway::tiyin((string) ($in['amount'] ?? '')) !== $payment->amount_tiyin) {
                    return -2;
                }
                // Click to‘lovni bekor qildi (kartadan yechilmadi va h.k.)
                if ((int) ($in['error'] ?? 0) < 0) {
                    $tx->update(['state' => -1]);
                    $this->payments->fail($payment, 'C'.(int) $in['error'], (string) ($in['error_note'] ?? ''));

                    return -9;
                }
                if (! $this->payments->acceptsFunds($payment)) {
                    return -9;
                }
                $this->escrow->fund($payment);
                $tx->update(['state' => 2]);

                return 0;
            });
        });

        return $this->reply($in, $error, ['merchant_confirm_id' => isset($tx) ? $tx->id : null]);
    }

    /** @param array<string, mixed> $in */
    private function signed(array $in, bool $complete): bool
    {
        $secret = (string) config('payments.click.secret_key');
        if ($secret === '' || (string) ($in['service_id'] ?? '') !== (string) config('payments.click.service_id')) {
            return false;
        }
        $parts = [$in['click_trans_id'] ?? '', $in['service_id'] ?? '', $secret, $in['merchant_trans_id'] ?? ''];
        if ($complete) {
            $parts[] = $in['merchant_prepare_id'] ?? '';
        }
        array_push($parts, $in['amount'] ?? '', $in['action'] ?? '', $in['sign_time'] ?? '');

        return hash_equals(md5(implode('', array_map('strval', $parts))), (string) ($in['sign_string'] ?? ''));
    }

    /** Faqat musbat butun son; massiv/matn bo‘lsa null — yomon format 500 bermasin (SEC-17). */
    public static function id(mixed $v): ?int
    {
        return (is_string($v) || is_int($v)) && ctype_digit((string) $v) && strlen((string) $v) < 19 ? (int) $v : null;
    }

    /**
     * Imzosi tekshirilmagan so‘rov o‘chirilmaydigan jurnalga to‘liq yozilmaydi: faqat Click maydonlari, qisqartirilgan (SEC-104).
     *
     * @param  array<string, mixed>  $in
     * @return array<string, string>
     */
    private static function brief(array $in): array
    {
        $known = array_intersect_key($in, array_flip(['click_trans_id', 'service_id', 'merchant_trans_id', 'merchant_prepare_id', 'amount', 'action', 'error', 'error_note', 'sign_time']));

        return array_map(fn (mixed $v) => is_scalar($v) ? mb_substr((string) $v, 0, 64) : '?', $known);
    }

    /** Kutilmagan xato HTTP 500 bermasin: -7 qaytadi, Click qayta uradi; iz jurnalda (ARCH-04). */
    private function guard(callable $run): int
    {
        try {
            return $run();
        } catch (Throwable $e) {
            report($e);
            WebhookLog::record('click', null, self::brief(request()->all()), ['exception' => class_basename($e)], 'exception');

            return -7;
        }
    }

    /**
     * @param  array<string, mixed>  $in
     * @param  array<string, int|null>  $extra
     */
    private function reply(array $in, int $error, array $extra): JsonResponse
    {
        WebhookLog::record('click', isset($extra['merchant_prepare_id']) || (string) ($in['action'] ?? '') === '0' ? 'prepare' : 'complete', $error === -1 ? self::brief($in) : $in, ['error' => $error], $error === 0 ? 'ok' : 'error');
        $out = [
            'click_trans_id' => $in['click_trans_id'] ?? null,
            'merchant_trans_id' => $in['merchant_trans_id'] ?? null,
            ...$extra,
            'error' => $error,
            'error_note' => self::NOTES[$error],
        ];
        $id = $extra['merchant_prepare_id'] ?? $extra['merchant_confirm_id'] ?? null;
        if ($id) {
            ProviderTransaction::whereKey($id)->update([
                'method' => isset($extra['merchant_prepare_id']) ? 'prepare' : 'complete',
                'request_payload' => json_encode(array_diff_key($in, ['sign_string' => 1])),
                'response_payload' => json_encode($out),
            ]);
        }

        return response()->json($out);
    }
}
