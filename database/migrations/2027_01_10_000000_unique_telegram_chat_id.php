<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** SEC-20: bitta Telegram chat — bitta hisob (NULL lar takrorlanishi mumkin). */
return new class extends Migration
{
    public function up(): void
    {
        // Mavjud takrorlar bo‘lsa, eng kichik id da qoladi
        $dups = DB::table('users')->whereNotNull('telegram_chat_id')->select('telegram_chat_id')->groupBy('telegram_chat_id')->havingRaw('count(*) > 1')->pluck('telegram_chat_id');
        foreach ($dups as $chat) {
            $keep = DB::table('users')->where('telegram_chat_id', $chat)->min('id');
            DB::table('users')->where('telegram_chat_id', $chat)->where('id', '!=', $keep)->update(['telegram_chat_id' => null]);
        }
        Schema::table('users', fn (Blueprint $t) => $t->unique('telegram_chat_id'));
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropUnique(['telegram_chat_id']));
    }
};
