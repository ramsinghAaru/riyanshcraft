<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailOtp extends Model
{
    protected $fillable = [
        'email',
        'purpose',
        'otp_hash',
        'verification_token',
        'attempts',
        'verified_at',
        'consumed_at',
        'expires_at',
        'ip_address',
    ];

    protected $hidden = [
        'otp_hash',
        'verification_token',
    ];

    protected $casts = [
        'attempts' => 'integer',
        'verified_at' => 'datetime',
        'consumed_at' => 'datetime',
        'expires_at' => 'datetime',
    ];
}
