<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SmsCode extends Model
{
    protected $guarded = [];

    protected $casts = ['expires_at' => 'datetime', 'used_at' => 'datetime'];
}
