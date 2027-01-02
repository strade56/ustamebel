<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/** Oylik kirish ko‘rigi uchun: kimda xodim huquqi bor (COMP-16). */
class UserStaff extends Command
{
    protected $signature = 'user:staff';

    protected $description = 'Xodimlar ro‘yxati: rol va 2FA holati';

    public function handle(): int
    {
        $this->table(['Telefon', 'Ism', 'Rol', '2FA'], User::role(UserGrantRole::ROLES)->with('roles')->orderBy('id')->get()
            ->map(fn (User $u) => [$u->phone, $u->name, $u->getRoleNames()->implode(', '), $u->totp_confirmed_at ? 'ha' : 'yo‘q']));

        return self::SUCCESS;
    }
}
