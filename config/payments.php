<?php

// Kalitlar faqat .env da. Merchant ma’lumoti bo‘lmasa — provayder o‘rniga sandbox sahifasi (FakePaymentGateway).
return [
    // Sandbox faqat local/testing da standart yoqiq; staging va prod da PAYMENTS_SANDBOX=true ni qo‘lda yozish shart
    'sandbox' => (bool) env('PAYMENTS_SANDBOX', in_array(env('APP_ENV', 'production'), ['local', 'testing'], true)),

    'payme' => [
        'merchant_id' => env('PAYME_MERCHANT_ID'),
        'login' => env('PAYME_LOGIN', 'Paycom'), // shortcut: login rasmiy hujjatda aniq ko‘rsatilmagan — Payme texnik mutaxassisidan tasdiqlansin
        'key' => env('PAYME_KEY'),
        'checkout_url' => env('PAYME_CHECKOUT_URL') ?: 'https://checkout.paycom.uz', // .env’da bo‘sh qator ham standartni beradi
        'account_field' => 'payment_id',
        'allowed_ips' => env('PAYME_ALLOWED_IPS'), // vergul bilan; bo‘sh = tekshirilmaydi
        'timeout_ms' => 43_200_000, // 12 soat — keyin holat -1, sabab 4
    ],

    'click' => [
        'service_id' => env('CLICK_SERVICE_ID'),
        'merchant_id' => env('CLICK_MERCHANT_ID'),
        'secret_key' => env('CLICK_SECRET_KEY'),
        'allowed_ips' => env('CLICK_ALLOWED_IPS'),
        'pay_url' => 'https://my.click.uz/services/pay',
        // Qaytarish (Merchant API): rasmiy hujjat bilan tasdiqlanmaguncha o‘chiq (ClickRefundProvider izohiga qarang)
        'api_url' => env('CLICK_API_URL', 'https://api.click.uz/v2/merchant'),
        'merchant_user_id' => env('CLICK_MERCHANT_USER_ID'),
        'refund_enabled' => (bool) env('CLICK_REFUND_ENABLED', false),
    ],
];
