<?php

namespace App\Http\Controllers\Webhooks;

use RuntimeException;

/** Payme JSON-RPC xatosi: kod va (hisob xatolarida) maydon nomi. */
class PaymeError extends RuntimeException
{
    public function __construct(int $code, public readonly ?string $data = null)
    {
        parent::__construct('payme', $code);
    }
}
