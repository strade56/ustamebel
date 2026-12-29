<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warranty_claims', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained();
            $t->string('status', 20)->default('open'); // open → answered → resolved
            $t->text('description');
            $t->text('reply')->nullable();
            $t->timestamp('due_at'); // usta javobi muddati
            $t->timestamp('answered_at')->nullable();
            $t->timestamp('escalated_at')->nullable(); // moderatorga (murojaatlar navbati) o‘tgan
            $t->timestamp('resolved_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'due_at']);
        });
        // Katta summali qaror: birinchi xodim taklifi, ikkinchi xodim tasdig‘ini kutadi (SEC-24)
        Schema::table('disputes', fn (Blueprint $t) => $t->json('proposal')->nullable());
    }

    public function down(): void
    {
        Schema::table('disputes', fn (Blueprint $t) => $t->dropColumn('proposal'));
        Schema::dropIfExists('warranty_claims');
    }
};
