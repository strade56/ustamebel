<?php

// Lokal dev-server uchun router: `php -d extension=pdo_sqlite -S 127.0.0.1:8000 -t public scripts/dev-router.php`
// (artisan serve ichki jarayonga -d bayroqlarini uzatmaydi).
chdir(__DIR__.'/../public');

return require __DIR__.'/../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php';
