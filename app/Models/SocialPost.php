<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class SocialPost extends Model
{
    protected $fillable = [
        'user_id',
        'vendor_profile_id',
        'product_id',
        'title',
        'caption_en',
        'caption_hi',
        'hashtags',
        'video_script',
        'cta_text',
        'product_url',
        'share_token',
        'ai_provider',
        'status',
    ];

    protected static function booted(): void
    {
        static::creating(function (SocialPost $post): void {
            if (empty($post->share_token)) {
                $post->share_token = strtolower(Str::random(16));
            }
        });
    }

    public function vendorProfile(): BelongsTo
    {
        return $this->belongsTo(VendorProfile::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function media(): HasMany
    {
        return $this->hasMany(SocialPostMedia::class);
    }

    public function platforms(): HasMany
    {
        return $this->hasMany(SocialPostPlatform::class);
    }

    public function publishLogs(): HasMany
    {
        return $this->hasMany(SocialPublishLog::class);
    }

    public function analytics(): HasMany
    {
        return $this->hasMany(SocialShareAnalytic::class);
    }
}
