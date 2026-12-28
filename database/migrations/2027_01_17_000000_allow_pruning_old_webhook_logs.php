<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// webhook_logs: o‘zgartirish taqiqlangan, faqat eskirgan qatorlar o‘chiriladi (WebhookLog::prunable).
// Chegara bir kun qisqaroq: baza soati UTC, created_at esa ilova vaqtida.
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER webhook_logs_immutable ON webhook_logs');
            DB::unprepared('CREATE TRIGGER webhook_logs_immutable BEFORE UPDATE ON webhook_logs FOR EACH ROW EXECUTE FUNCTION forbid_mutation()');
            DB::unprepared("CREATE TRIGGER webhook_logs_keep_recent BEFORE DELETE ON webhook_logs FOR EACH ROW WHEN (OLD.created_at > now() - (CASE WHEN OLD.status = 'error' THEN 29 ELSE 364 END) * interval '1 day') EXECUTE FUNCTION forbid_mutation()");
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::unprepared('DROP TRIGGER webhook_logs_no_delete');
            DB::unprepared("CREATE TRIGGER webhook_logs_no_delete BEFORE DELETE ON webhook_logs WHEN OLD.created_at > datetime('now', CASE WHEN OLD.status = 'error' THEN '-29 days' ELSE '-364 days' END) BEGIN SELECT RAISE(ABORT, 'webhook_logs is append-only'); END");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER webhook_logs_keep_recent ON webhook_logs');
            DB::unprepared('DROP TRIGGER webhook_logs_immutable ON webhook_logs');
            DB::unprepared('CREATE TRIGGER webhook_logs_immutable BEFORE UPDATE OR DELETE ON webhook_logs FOR EACH ROW EXECUTE FUNCTION forbid_mutation()');
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::unprepared('DROP TRIGGER webhook_logs_no_delete');
            DB::unprepared("CREATE TRIGGER webhook_logs_no_delete BEFORE DELETE ON webhook_logs BEGIN SELECT RAISE(ABORT, 'webhook_logs is append-only'); END");
        }
    }
};
