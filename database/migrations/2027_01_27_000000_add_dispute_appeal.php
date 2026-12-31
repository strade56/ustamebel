<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// FUNC-33: qaror e’lon qilinadi, shikoyat muddati o‘tgach bajariladi
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('disputes', function (Blueprint $t) {
            $t->json('ruling')->nullable(); // {by, second, decision, refund, justification}
            $t->timestamp('appeal_until')->nullable(); // to‘la bo‘lsa — qaror bajarilishini kutmoqda
            $t->timestamp('appealed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('disputes', fn (Blueprint $t) => $t->dropColumn(['ruling', 'appeal_until', 'appealed_at']));
    }
};
