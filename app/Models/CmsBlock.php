<?php

namespace App\Models;

use App\Services\SeoService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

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
        'meta_keywords',
        'og_image',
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

    protected static function booted(): void
    {
        static::saving(function (CmsBlock $block): void {
            if (trim((string) $block->title) === '') {
                return;
            }
            $table = $block->getTable();
            $auto = SeoService::buildPageSeoMetadata([
                'title' => $block->title,
                'slug' => $block->slug,
                'subtitle' => $block->subtitle,
                'content' => $block->content,
                'meta_title' => $block->attributes['meta_title'] ?? null,
                'meta_description' => $block->attributes['meta_description'] ?? null,
                'meta_keywords' => $block->attributes['meta_keywords'] ?? null,
                'og_image' => $block->attributes['og_image'] ?? null,
            ]);
            if (trim((string) ($block->attributes['meta_title'] ?? '')) === '' && ! empty($auto['meta_title'])) {
                $block->attributes['meta_title'] = $auto['meta_title'];
            }
            if (trim((string) ($block->attributes['meta_description'] ?? '')) === '' && ! empty($auto['meta_description'])) {
                $block->attributes['meta_description'] = $auto['meta_description'];
            }
            if (Schema::hasColumn($table, 'meta_keywords') && trim((string) ($block->attributes['meta_keywords'] ?? '')) === '' && ! empty($auto['meta_keywords'])) {
                $block->attributes['meta_keywords'] = $auto['meta_keywords'];
            }
            if (Schema::hasColumn($table, 'og_image') && trim((string) ($block->attributes['og_image'] ?? '')) === '' && ! empty($auto['og_image'])) {
                $block->attributes['og_image'] = $auto['og_image'];
            }
        });
    }

    public function getOgImageAttribute(?string $value): ?string
    {
        if (trim((string) $value) !== '') {
            return $value;
        }
        if (trim((string) $this->slug) === '') {
            return null;
        }

        return '/og/render.png?type=page&slug=' . urlencode($this->slug);
    }
}
