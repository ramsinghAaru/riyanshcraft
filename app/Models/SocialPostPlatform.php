<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SocialPostPlatform extends Model
{
    protected $fillable = [
        'social_post_id',
        'social_account_id',
        'platform',
        'publish_mode',
        'publish_status',
        'external_post_id',
        'external_post_url',
        'published_at',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
        ];
    }

    public function socialPost(): BelongsTo
    {
        return $this->belongsTo(SocialPost::class);
    }

    public function socialAccount(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class);
    }
}
