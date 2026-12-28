<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_notices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 60); // to‘liq tarjima kaliti: notify.<key> yoki usernotice.<kind>
            $t->json('params')->nullable();
            $t->timestamp('read_at')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['user_id', 'read_at']);
        });

        Schema::create('support_tickets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete(); // null — kira olmagan mehmon
            $t->foreignId('order_id')->nullable()->constrained();
            $t->string('phone', 12);
            $t->string('topic', 16);
            $t->text('body'); // shifrlangan
            $t->string('status', 12)->default('open'); // open | answered
            $t->text('reply')->nullable(); // shifrlangan
            $t->foreignId('replied_by')->nullable()->constrained('users');
            $t->timestamp('replied_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'id']);
            $t->index(['phone', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_tickets');
        Schema::dropIfExists('user_notices');
    }
};
