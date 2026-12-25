<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('disputes', fn (Blueprint $t) => $t->timestamp('extended_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('disputes', fn (Blueprint $t) => $t->dropColumn('extended_at'));
    }
};
