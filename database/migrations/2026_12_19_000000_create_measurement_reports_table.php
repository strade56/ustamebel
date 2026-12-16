<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // O‘lchash dalolatnomasi: buyurtmaga bitta; foto va imzo media (local disk)
        Schema::create('measurement_reports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->unique()->constrained();
            $t->foreignId('measurer_id')->constrained('users');
            $t->unsignedSmallInteger('width_mm');
            $t->unsignedSmallInteger('height_mm');
            $t->unsignedSmallInteger('depth_mm');
            $t->unsignedSmallInteger('wall_skew_mm')->default(0);
            $t->unsignedSmallInteger('socket_height_mm');
            $t->unsignedSmallInteger('plinth_mm');
            $t->string('note', 1000)->nullable();
            $t->string('signer_name');
            $t->timestamp('signed_at');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('measurement_reports');
    }
};
