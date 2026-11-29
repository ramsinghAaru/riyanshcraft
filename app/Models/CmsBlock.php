<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CmsBlock extends Model
{
    protected $fillable = [
        'slug',
        'block_type',
        'title',
        'subtitle',
        'content',
        'builder_data',
        'image_path',
        'cta_label',
        'cta_url',
        'meta_title',
        'meta_description',
        'placement',
        'sort_order',
        'is_active',
        'show_in_header',
        'show_in_footer',
    ];

    protected function casts(): array
    {
        return [
            'builder_data' => 'array',
            'is_active' => 'boolean',
            'show_in_header' => 'boolean',
            'show_in_footer' => 'boolean',
        ];
    }
}
