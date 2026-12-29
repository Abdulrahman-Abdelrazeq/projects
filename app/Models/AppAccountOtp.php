<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AppAccountOtp extends Model
{
    const MAX_ATTEMPTS = 5;

    protected $guarded = ['id'];
    protected $casts = ['payload' => 'array'];
    protected $dates = ['expires_at'];
}
