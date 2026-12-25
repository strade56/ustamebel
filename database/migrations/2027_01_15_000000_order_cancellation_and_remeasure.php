<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kelishilgan bekor: kim taklif qildi, sabab va o‘sha paytda escrowda turgan summa
        Schema::table('orders', function (Blueprint $t) {
            $t->foreignId('cancel_requested_by')->nullable()->constrained('users');
            $t->string('cancel_reason', 300)->nullable();
            $t->unsignedBigInteger('cancel_refund_tiyin')->nullable();
            $t->dropUnique(['request_id']);
            $t->dropUnique(['offer_id']);
        });
        Schema::table('measurement_reports', function (Blueprint $t) {
            $t->timestamp('superseded_at')->nullable();
            $t->dropUnique(['order_id']);
        });
        // Bekor bo‘lgan buyurtma so‘rovni band qilmaydi; almashtirilgan dalolatnoma arxivda qoladi
        DB::statement("CREATE UNIQUE INDEX orders_request_id_active_unique ON orders (request_id) WHERE status <> 'cancelled'");
        DB::statement("CREATE UNIQUE INDEX orders_offer_id_active_unique ON orders (offer_id) WHERE status <> 'cancelled'");
        DB::statement('CREATE UNIQUE INDEX measurement_reports_order_id_current_unique ON measurement_reports (order_id) WHERE superseded_at IS NULL');
    }

    public function down(): void
    {
        foreach (['orders_request_id_active_unique', 'orders_offer_id_active_unique', 'measurement_reports_order_id_current_unique'] as $index) {
            DB::statement("DROP INDEX $index");
        }
        Schema::table('measurement_reports', function (Blueprint $t) {
            $t->dropColumn('superseded_at');
            $t->unique('order_id');
        });
        Schema::table('orders', function (Blueprint $t) {
            $t->dropConstrainedForeignId('cancel_requested_by');
            $t->dropColumn(['cancel_reason', 'cancel_refund_tiyin']);
            $t->unique('request_id');
            $t->unique('offer_id');
        });
    }
};
