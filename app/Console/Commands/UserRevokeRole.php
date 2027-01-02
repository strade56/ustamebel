<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Order;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Ishdan ketgan xodimning rolini olish: rol har so‘rovda tekshiriladi, shuning uchun darhol kuchga kiradi (COMP-16). */
class UserRevokeRole extends Command
{
    protected $signature = 'user:revoke-role {phone : 998XXXXXXXXX} {role : admin, moderator yoki measurer}';

    protected $description = 'Xodim rolini olib tashlash (oxirgi admin olinmaydi)';

    public function handle(): int
    {
        $role = $this->argument('role');
        $user = User::where('phone', Phone::normalize($this->argument('phone')))->first();
        if (! in_array($role, UserGrantRole::ROLES, true) || ! $user?->hasRole($role)) {
            $this->error('Bunday rolli foydalanuvchi topilmadi. Xodimlar: php artisan user:staff');

            return self::FAILURE;
        }
        if ($role === 'admin' && User::role('admin')->count() === 1) {
            $this->error('Bu oxirgi admin. Avval boshqasiga bering: php artisan user:grant-role');

            return self::FAILURE;
        }
        DB::transaction(function () use ($user, $role) {
            $user->removeRole($role);
            if (! $user->hasAnyRole(['admin', 'moderator'])) {
                $user->forceFill(['totp_secret' => null, 'totp_confirmed_at' => null, 'totp_last_step' => null])->save(); // qayta olinsa 2FA yangidan ulanadi
            }
            AuditLog::record('auth.role_revoked', $user, ['meta' => ['role' => $role, 'via' => 'artisan']]);
        });
        $this->info("Rol olindi: $role");
        if ($role === 'measurer' && $left = Order::where('measurer_id', $user->id)->where('status', 'measuring')->pluck('number')->implode(', ')) {
            $this->warn("O‘lchovi tugamagan buyurtmalar, admin panelda boshqa o‘lchovchiga bering: $left");
        }

        return self::SUCCESS;
    }
}
