<?php

namespace App\Domain\Payouts;

use RuntimeException;

/** Xato emas: pulni xodim o‘tkazadi; yechish `pending` qoladi. */
class PayoutAwaiting extends RuntimeException {}
