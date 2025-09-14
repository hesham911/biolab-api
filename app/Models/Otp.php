<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Otp extends Model
{
    protected $fillable = [
        'otpable_type','otpable_id',
        'channel','destination','purpose','code_hash',
        'session_token','attempts','resend_count',
        'expires_at','verified_at','used_at',
        'ip','user_agent',
    ];

    protected $casts = [
        'expires_at'  => 'datetime',
        'verified_at' => 'datetime',
        'used_at'     => 'datetime',
    ];

    public function otpable(): MorphTo
    {
        return $this->morphTo();
    }
}
