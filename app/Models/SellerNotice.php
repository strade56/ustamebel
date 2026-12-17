<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Usta kabinetidagi bildirishnoma (savol, sertifikat qarori). Matn o‘qilayotganda tarjima qilinadi. */
class SellerNotice extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['params' => 'array', 'read_at' => 'datetime', 'created_at' => 'datetime'];
}
