<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reviews', fn (Blueprint $t) => $t->timestamp('hidden_at')->nullable()); // moderator yashirgan (FUNC-17)
        Schema::table('seller_reports', fn (Blueprint $t) => $t->foreignId('review_id')->nullable()->constrained()->cascadeOnDelete()); // shikoyat aniq sharhga
    }

    public function down(): void
    {
        Schema::table('seller_reports', fn (Blueprint $t) => $t->dropConstrainedForeignId('review_id'));
        Schema::table('reviews', fn (Blueprint $t) => $t->dropColumn('hidden_at'));
    }
};
