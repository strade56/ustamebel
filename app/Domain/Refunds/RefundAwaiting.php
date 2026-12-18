<?php

namespace App\Domain\Refunds;

use RuntimeException;

/** Xato emas: qaytarish provayder tomonida (kabinetda) bajarilishi kerak; so‘rov `pending` qoladi, urinish sanalmaydi. */
class RefundAwaiting extends RuntimeException {}
