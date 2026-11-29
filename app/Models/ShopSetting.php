<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShopSetting extends Model
{
    protected $fillable = [
        'shop_id',
        'theme_key',
        'accent_color',
        'secondary_color',
        'return_policy',
        'shipping_policy',
        'privacy_policy',
        'about_story',
        'social_links',
        'announcement_text',
        'show_contact_info',
    ];

    protected function casts(): array
    {
        return [
            'social_links' => 'array',
            'show_contact_info' => 'boolean',
        ];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }
}
