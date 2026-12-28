<?php

namespace App\Console\Commands;

use App\Domain\Users\ModerationService;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/** Foydalanuvchi so‘rovi bo‘yicha shaxsiy ma’lumotni o‘chirish (SEC-23). Admin panelda ham bor: Murojaatlar. */
class UserAnonymize extends Command
{
    protected $signature = 'user:anonymize {phone : 998XXXXXXXXX}';

    protected $description = 'Foydalanuvchi shaxsiy ma’lumotini anonimlashtirish (qaytarib bo‘lmaydi)';

    public function handle(ModerationService $moderation): int
    {
        $user = User::where('phone', $this->argument('phone'))->first();
        if (! $user) {
            $this->error('Foydalanuvchi topilmadi');

            return self::FAILURE;
        }
        try {
            $moderation->anonymize($user);
        } catch (ValidationException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info('Anonimlashtirildi');

        return self::SUCCESS;
    }
}
