<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->text('body')->nullable();
            $table->string('caption')->nullable(); // foto izohi
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['order_id', 'id']);
        });

        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained();
            $table->foreignId('seller_id')->constrained();
            $table->foreignId('buyer_id')->constrained('users');
            $table->unsignedTinyInteger('rating');
            $table->unsignedTinyInteger('quality');
            $table->unsignedTinyInteger('deadline');
            $table->unsignedTinyInteger('communication');
            $table->unsignedTinyInteger('cleanliness');
            $table->json('tags')->nullable();
            $table->text('body')->nullable();
            $table->boolean('anonymous')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
        Schema::dropIfExists('messages');
    }
};
