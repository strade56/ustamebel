<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seller_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->foreignId('asker_id')->constrained('users');
            $table->string('body', 500);
            $table->string('answer', 1000)->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();
            $table->index(['seller_id', 'answered_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seller_questions');
    }
};
