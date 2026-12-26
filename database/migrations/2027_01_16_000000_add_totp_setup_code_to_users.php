<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('totp_setup_code')->nullable(); // xesh: birinchi ulash uchun bir martalik kod
            $t->timestamp('totp_setup_expires_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['totp_setup_code', 'totp_setup_expires_at']));
    }
};
