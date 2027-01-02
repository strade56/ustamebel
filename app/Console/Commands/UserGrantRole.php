<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Xodim ochish: toza prod bazada birinchi admin faqat shu yo‘l bilan paydo bo‘ladi. */
class UserGrantRole extends Command
{
    private const ROLES = ['admin', 'moderator', 'measurer'];

    protected $signature = 'user:grant-role {phone : 998XXXXXXXXX} {role : admin, moderator yoki measurer}';

    protected $description = 'Telefon egasiga xodim rolini berish (foydalanuvchi bo‘lmasa yaratiladi)';

    public function handle(): int
    {
        $phone = Phone::normalize($this->argument('phone'));
        $role = $this->argument('role');
        if (! $phone || ! in_array($role, self::ROLES, true)) {
            $this->error('Telefon 998XXXXXXXXX, rol: '.implode(', ', self::ROLES));

            return self::FAILURE;
        }
        $code = DB::transaction(function () use ($phone, $role) {
            $user = User::firstOrCreate(['phone' => $phone]);
            $user->assignRole($role);
            if ($role !== 'measurer') {
                $user->forceFill(['remember_token' => null])->save(); // xaridorlik davridagi “eslab qolish” cookie’si xodimga o‘tmasin (SEC-02)
            }
            AuditLog::record('auth.role_granted', $user, ['meta' => ['role' => $role, 'via' => 'artisan']]);

            return $role !== 'measurer' && ! $user->totp_confirmed_at ? $user->issueTotpSetupCode() : null;
        });
        $this->info("Rol berildi: $role");
        if ($code) {
            $this->line("2FA ulash kodi (3 kun, bir martalik), xodimga shaxsan bering: $code");
        }

        return self::SUCCESS;
    }
}
