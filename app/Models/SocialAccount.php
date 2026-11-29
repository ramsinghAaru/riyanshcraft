<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;
use Throwable;

class SocialAccount extends Model
{
    protected $fillable = [
        'user_id',
        'vendor_profile_id',
        'platform',
        'account_name',
        'account_handle',
        'external_account_id',
        'page_id',
        'access_token',
        'refresh_token',
        'token_expires_at',
        'scopes',
        'meta',
        'status',
        'last_synced_at',
    ];

    protected $hidden = [
        'access_token',
        'refresh_token',
    ];

    protected $appends = [
        'is_expired',
        'has_refresh_token',
    ];

    protected function casts(): array
    {
        return [
            'token_expires_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'scopes' => 'array',
            'meta' => 'array',
        ];
    }

    protected function accessToken(): Attribute
    {
        return Attribute::make(
            get: function (?string $value): ?string {
                if (! $value) {
                    return null;
                }
                try {
                    return Crypt::decryptString($value);
                } catch (Throwable) {
                    return null;
                }
            },
            set: fn (?string $value): ?string => $value ? Crypt::encryptString($value) : null,
        );
    }

    protected function refreshToken(): Attribute
    {
        return Attribute::make(
            get: function (?string $value): ?string {
                if (! $value) {
                    return null;
                }
                try {
                    return Crypt::decryptString($value);
                } catch (Throwable) {
                    return null;
                }
            },
            set: fn (?string $value): ?string => $value ? Crypt::encryptString($value) : null,
        );
    }

    public function getIsExpiredAttribute(): bool
    {
        if ($this->status === 'expired') {
            return true;
        }

        return $this->token_expires_at !== null && $this->token_expires_at->isPast();
    }

    public function getHasRefreshTokenAttribute(): bool
    {
        return ! empty($this->refresh_token);
    }

    public function vendorProfile(): BelongsTo
    {
        return $this->belongsTo(VendorProfile::class);
    }

    public function platformPublishes(): HasMany
    {
        return $this->hasMany(SocialPostPlatform::class);
    }
}
