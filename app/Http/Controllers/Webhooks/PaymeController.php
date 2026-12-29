<?php

namespace App\Http\Controllers\Webhooks;

use App\Domain\Orders\EscrowService;
use App\Domain\Payments\PaymentService;
use App\Domain\Refunds\RefundService;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\ProviderTransaction;
use App\Models\WebhookLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Payme Merchant API (JSON-RPC 2.0), developer.help.paycom.uz/metody-merchant-api.
 * HTTP holati doim 200; xato — {error:{code, message:{ru,uz,en}, data}}.
 * Summa tiyinda, vaqt — ms. Hisob maydoni: account.payment_id.
 */
class PaymeController extends Controller
{
    private const MESSAGES = [
        -32504 => ['Недостаточно привилегий', 'Ruxsat yo‘q', 'Insufficient privileges'],
        -32700 => ['Ошибка разбора JSON', 'JSON xato', 'Parse error'],
        -32600 => ['Неверный RPC-запрос', 'Noto‘g‘ri RPC so‘rov', 'Invalid RPC request'],
        -32400 => ['Внутренняя ошибка', 'Ichki xato', 'Internal error'],
        -32601 => ['Метод не найден', 'Metod topilmadi', 'Method not found'],
        -31001 => ['Неверная сумма', 'Noto‘g‘ri summa', 'Wrong amount'],
        -31003 => ['Транзакция не найдена', 'Tranzaksiya topilmadi', 'Transaction not found'],
        -31007 => ['Невозможно отменить транзакцию', 'Tranzaksiyani bekor qilib bo‘lmaydi', 'Unable to cancel transaction'],
        -31008 => ['Невозможно выполнить операцию', 'Amalni bajarib bo‘lmaydi', 'Unable to perform operation'],
        -31050 => ['Платёж не найден', 'To‘lov topilmadi', 'Payment not found'],
        -31051 => ['Платёж недоступен для оплаты', 'To‘lov qabul qilinmaydi', 'Payment is not available'],
    ];

    public function __construct(private PaymentService $payments, private EscrowService $escrow, private RefundService $refunds) {}

    public function __invoke(Request $request): JsonResponse
    {
        $body = json_decode($request->getContent(), true);
        $id = is_array($body) ? ($body['id'] ?? null) : null;

        if (! $this->authorized($request)) {
            // Kalit noto‘g‘ri sozlangan bo‘lsa hamma to‘lov to‘xtaydi — xodim bilsin; tanasi yozilmaydi (ARCH-21)
            if (Cache::add('payme-unauthorized', 1, now()->addMinutes(10))) {
                Log::critical('[payme] noto‘g‘ri kalit bilan so‘rov keldi', ['ip' => $request->ip()]);
            }

            return $this->error($id, -32504);
        }
        if (! is_array($body)) {
            return $this->error(null, -32700);
        }
        if (! is_string($body['method'] ?? null) || ! is_array($body['params'] ?? null)) {
            return $this->error($id, -32600);
        }

        $method = $body['method'];
        $params = $body['params'];
        $handler = [
            'CheckPerformTransaction' => 'checkPerform',
            'CreateTransaction' => 'create',
            'PerformTransaction' => 'perform',
            'CancelTransaction' => 'cancel',
            'CheckTransaction' => 'check',
            'GetStatement' => 'statement',
        ][$method] ?? null;
        if (! $handler) {
            return $this->error($id, -32601, $method);
        }

        if (in_array($handler, ['create', 'perform'], true)) {
            DB::transaction(fn () => $this->expireIfTimedOut($params['id'] ?? null));
        }
        try {
            $result = DB::transaction(fn () => $this->{$handler}($params));
        } catch (PaymeError $e) {
            $this->remember($params, $method, ['error' => $e->getCode()]);
            WebhookLog::record('payme', $method, $params, ['error' => $e->getCode()], 'error');

            return $this->error($id, $e->getCode(), $e->data);
        } catch (Throwable $e) {
            // Kutilmagan xato: HTTP 500 emas, JSON-RPC -32400; Payme qayta uradi, jurnalda iz qoladi (ARCH-04)
            report($e);
            WebhookLog::record('payme', $method, $params, ['exception' => class_basename($e)], 'exception');

            return $this->error($id, -32400);
        }
        $this->remember($params, $method, $result);
        WebhookLog::record('payme', $method, $params, $result, 'ok');

        return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result]);
    }

    /** @param array<string, mixed> $p */
    /** @param array<string, mixed> $p
     * @return array<string, mixed> */
    private function checkPerform(array $p): array
    {
        $this->payable($p);

        return ['allow' => true];
    }

    /** @param array<string, mixed> $p */
    /** @param array<string, mixed> $p
     * @return array<string, mixed> */
    private function create(array $p): array
    {
        $tx = $this->tx($p['id'] ?? null, required: false);
        if ($tx) {
            if ($tx->state !== 1) {
                throw new PaymeError(-31008);
            }

            return ['create_time' => $tx->create_time, 'transaction' => (string) $tx->id, 'state' => $tx->state];
        }

        $payment = $this->payable($p);
        // Bir martalik hisob: shu to‘lovda kutilayotgan boshqa tranzaksiya bo‘lsa — -31008
        if ($payment->transactions()->where('provider', 'payme')->where('state', 1)->exists()) {
            throw new PaymeError(-31008);
        }
        $tx = $payment->transactions()->create([
            'provider' => 'payme',
            'external_id' => (string) $p['id'],
            'method' => 'CreateTransaction',
            'state' => 1,
            'provider_time' => (int) ($p['time'] ?? 0),
            'create_time' => $this->now(),
        ]);
        $payment->forceFill(['status' => 'pending'])->save();

        return ['create_time' => $tx->create_time, 'transaction' => (string) $tx->id, 'state' => 1];
    }

    /** @param array<string, mixed> $p */
    /** @param array<string, mixed> $p
     * @return array<string, mixed> */
    private function perform(array $p): array
    {
        $tx = $this->tx($p['id'] ?? null);
        if ($tx->state === 1) {
            $payment = $tx->payment()->firstOrFail();
            if (! $this->payments->acceptsFunds($payment)) {
                throw new PaymeError(-31008);
            }
            $this->escrow->fund($payment);
            $tx->update(['state' => 2, 'perform_time' => $this->now()]);
        } elseif ($tx->state !== 2) {
            throw new PaymeError(-31008);
        }

        return ['transaction' => (string) $tx->id, 'perform_time' => $tx->perform_time, 'state' => $tx->state];
    }

    /** @param array<string, mixed> $p */
    /** @param array<string, mixed> $p
     * @return array<string, mixed> */
    private function cancel(array $p): array
    {
        $tx = $this->tx($p['id'] ?? null);
        if ($tx->state === 1) {
            $reason = (int) ($p['reason'] ?? 10);
            $tx->update(['state' => -1, 'cancel_time' => $this->now(), 'reason' => $reason]);
            $this->payments->fail($tx->payment()->firstOrFail(), "P-$reason", __("payment.payme_reason.$reason"));
        } elseif ($tx->state === 2) {
            // Bajarilgan to‘lovni faqat bizda shu to‘lov uchun to‘liq qaytarish qarori bo‘lsa bekor qilamiz (nizo/bekor); aks holda xizmat/pul escrowda — -31007
            $refund = $this->refunds->pendingFullFor($tx->payment()->firstOrFail());
            if (! $refund) {
                throw new PaymeError(-31007);
            }
            $tx->update(['state' => -2, 'cancel_time' => $this->now(), 'reason' => (int) ($p['reason'] ?? 10)]);
            $this->refunds->settle($refund, 'payme-'.$tx->id);
        }

        return ['transaction' => (string) $tx->id, 'cancel_time' => $tx->cancel_time, 'state' => $tx->state];
    }

    /** @param array<string, mixed> $p */
    /** @param array<string, mixed> $p
     * @return array<string, mixed> */
    private function check(array $p): array
    {
        $tx = $this->tx($p['id'] ?? null);

        return [
            'create_time' => $tx->create_time,
            'perform_time' => $tx->perform_time ?? 0,
            'cancel_time' => $tx->cancel_time ?? 0,
            'transaction' => (string) $tx->id,
            'state' => $tx->state,
            'reason' => $tx->reason,
        ];
    }

    /** @param array<string, mixed> $p */
    /** @param array<string, mixed> $p
     * @return array<string, mixed> */
    private function statement(array $p): array
    {
        $txs = ProviderTransaction::with('payment')->where('provider', 'payme')
            ->whereBetween('create_time', [(int) ($p['from'] ?? 0), (int) ($p['to'] ?? 0)])
            ->orderBy('create_time')->get();

        return ['transactions' => $txs->map(fn (ProviderTransaction $tx) => [
            'id' => $tx->external_id,
            'time' => $tx->provider_time,
            'amount' => $tx->payment->amount_tiyin,
            'account' => [config('payments.payme.account_field') => (string) $tx->payment_id],
            'create_time' => $tx->create_time,
            'perform_time' => $tx->perform_time ?? 0,
            'cancel_time' => $tx->cancel_time ?? 0,
            'transaction' => (string) $tx->id,
            'state' => $tx->state,
            'reason' => $tx->reason,
            'receivers' => null,
        ])->all()];
    }

    /** Hisob (account.payment_id) va summani tekshiradi. @param array<string, mixed> $p */
    /** @param array<string, mixed> $p */
    private function payable(array $p): Payment
    {
        $field = config('payments.payme.account_field');
        $payment = Payment::where('provider', 'payme')->lockForUpdate()->find(ClickController::id($p['account'][$field] ?? null)); // ARCH-05: parallel CreateTransaction poygasi
        if (! $payment) {
            throw new PaymeError(-31050, $field);
        }
        if (! $this->payments->acceptsFunds($payment)) {
            throw new PaymeError(-31051, $field);
        }
        if (! is_int($p['amount'] ?? null) || $p['amount'] !== $payment->amount_tiyin) {
            throw new PaymeError(-31001);
        }

        return $payment;
    }

    private function tx(mixed $externalId, bool $required = true): ?ProviderTransaction
    {
        $tx = is_string($externalId)
            ? ProviderTransaction::where('provider', 'payme')->where('external_id', $externalId)->lockForUpdate()->first()
            : null;
        if (! $tx && $required) {
            throw new PaymeError(-31003);
        }

        return $tx;
    }

    /** 12 soat ichida bajarilmagan tranzaksiya bekor (holat -1, sabab 4); keyin handler -31008 qaytaradi. */
    private function expireIfTimedOut(mixed $externalId): void
    {
        $tx = $this->tx($externalId, required: false);
        if ($tx?->state === 1 && $this->now() - (int) $tx->create_time > config('payments.payme.timeout_ms')) {
            $tx->update(['state' => -1, 'cancel_time' => $this->now(), 'reason' => 4]);
            $this->payments->fail($tx->payment()->firstOrFail(), 'P-4', __('payment.payme_reason.4'));
        }
    }

    private function authorized(Request $request): bool
    {
        $c = config('payments.payme');
        $expected = 'Basic '.base64_encode($c['login'].':'.$c['key']);

        return $c['key'] && hash_equals($expected, (string) $request->header('Authorization'));
    }

    /** So‘nggi chaqiruvni tranzaksiya yozuvida saqlaydi (PLAN: har callback provider_transactions’da). @param array<string, mixed> $p */
    /** @param array<string, mixed> $p */
    private function remember(array $p, string $method, mixed $response): void
    {
        if (is_string($p['id'] ?? null)) {
            ProviderTransaction::where('provider', 'payme')->where('external_id', $p['id'])
                ->update(['method' => $method, 'request_payload' => json_encode($p), 'response_payload' => json_encode($response)]);
        }
    }

    private function error(mixed $id, int $code, mixed $data = null): JsonResponse
    {
        [$ru, $uz, $en] = self::MESSAGES[$code] ?? self::MESSAGES[-31008];

        return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'error' => array_filter([
            'code' => $code,
            'message' => ['ru' => $ru, 'uz' => $uz, 'en' => $en],
            'data' => $data,
        ], fn ($v) => $v !== null)]);
    }

    private function now(): int
    {
        return now()->getTimestampMs();
    }
}
