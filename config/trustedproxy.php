<?php

return [
    // Proksi/load balancer ortida haqiqiy mijoz IP’si (throttle va audit_log uchun): "*" yoki "10.0.0.1,10.0.0.2".
    // Konfiguratsiyada turadi: config:cache dan keyin env() bo‘sh qaytadi.
    'proxies' => env('TRUSTED_PROXIES'),
];
