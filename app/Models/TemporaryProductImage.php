<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TemporaryProductImage extends Model
{
    protected $fillable = [
        'vendor_profile_id',
        'storage_driver',
        'storage_path',
        'url',
        'original_name',
        'mime_type',
        'original_size_bytes',
        'compressed_size_bytes',
        'width',
        'height',
        'is_used',
        'used_product_id',
        'used_at',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'original_size_bytes' => 'integer',
            'compressed_size_bytes' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'is_used' => 'boolean',
            'used_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function vendorProfile(): BelongsTo
    {
        return $this->belongsTo(VendorProfile::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'used_product_id');
    }
}
