<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SocialPostMedia extends Model
{
    protected $table = 'social_post_media';

    protected $fillable = [
        'social_post_id',
        'user_id',
        'vendor_profile_id',
        'product_id',
        'media_type',
        'template_key',
        'file_path',
        'format',
        'mime_type',
    ];

    public function socialPost(): BelongsTo
    {
        return $this->belongsTo(SocialPost::class);
    }

    public function vendorProfile(): BelongsTo
    {
        return $this->belongsTo(VendorProfile::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
