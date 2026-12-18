<?php

namespace App\Domain\Refunds;

/** Avtomatik qaytarib bo‘lmaydi yoki natija noaniq: qayta urinilmaydi, so‘rov darhol `failed` (qo‘lda ko‘riladi). */
class RefundNeedsManual extends RefundFailed {}
