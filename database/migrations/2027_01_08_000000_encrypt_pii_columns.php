<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// SEC-23: STIR, bank rekvizitlari va buyurtma manzili bazada shifrlangan saqlanadi (modellarda `encrypted` cast).
return new class extends Migration
{
    /** jadval => [ustunlar] */
    private const COLUMNS = ['sellers' => ['stir'], 'seller_documents' => ['data'], 'requests' => ['address', 'apartment', 'floor']];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $cols) {
            Schema::table($table, function (Blueprint $t) use ($table, $cols) {
                foreach ($cols as $col) {
                    $nullable = ! ($table === 'requests' && $col === 'address');
                    $nullable ? $t->text($col)->nullable()->change() : $t->text($col)->change();
                }
            });
            DB::table($table)->orderBy('id')->each(function ($row) use ($table, $cols) {
                $set = [];
                foreach ($cols as $col) {
                    $v = $row->$col;
                    if ($v !== null && ! $this->encrypted((string) $v)) {
                        $set[$col] = Crypt::encryptString((string) $v);
                    }
                }
                $set && DB::table($table)->where('id', $row->id)->update($set);
            });
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => $cols) {
            DB::table($table)->orderBy('id')->each(function ($row) use ($table, $cols) {
                $set = [];
                foreach ($cols as $col) {
                    $v = $row->$col;
                    if ($v !== null && $this->encrypted((string) $v)) {
                        $set[$col] = Crypt::decryptString((string) $v);
                    }
                }
                $set && DB::table($table)->where('id', $row->id)->update($set);
            });
        }
        // Ustun turlari matn bo‘lib qoladi (torayish ma’lumot yo‘qotishi mumkin)
    }

    /** Laravel shifrlangan qiymati: base64(json{iv,value,mac}). */
    private function encrypted(string $v): bool
    {
        $d = json_decode((string) base64_decode($v, true), true);

        return is_array($d) && isset($d['iv'], $d['value'], $d['mac']);
    }
};
