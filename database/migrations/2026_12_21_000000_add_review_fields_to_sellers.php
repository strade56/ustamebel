<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sellers', function (Blueprint $table) {
            $table->timestamp('submitted_at')->nullable(); // tekshiruvga topshirilgan vaqt (SLA shundan)
            $table->text('review_note')->nullable(); // moderator izohi
        });
    }

    public function down(): void
    {
        Schema::table('sellers', function (Blueprint $table) {
            $table->dropColumn(['submitted_at', 'review_note']);
        });
    }
};
