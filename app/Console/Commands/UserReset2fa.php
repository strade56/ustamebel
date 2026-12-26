<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Console\Command;

/** Xodim telefonini yo‘qotganda: TOTP o‘chiriladi, keyingi kirishda qayta sozlanadi. */
class UserReset2fa extends Command
{
    protected $signature = 'user:reset-2fa {phone : 998XXXXXXXXX}';

    protected $description = 'Foydalanuvchining TOTP (2FA) sozlamasini o‘chirish';

    public function handle(): int
    {
        $user = User::where('phone', $this->argument('phone'))->first();
        if (! $user) {
            $this->error('Foydalanuvchi topilmadi');

            return self::FAILURE;
        }
        $user->forceFill(['totp_secret' => null, 'totp_confirmed_at' => null, 'totp_last_step' => null])->save();
        AuditLog::record('auth.2fa_reset', $user, ['meta' => ['via' => 'artisan']]);
        $this->info('2FA o‘chirildi');
        $this->line('Qayta ulash kodi (3 kun, bir martalik), xodimga shaxsan bering: '.$user->issueTotpSetupCode());

        return self::SUCCESS;
    }
}
