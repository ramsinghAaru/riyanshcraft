<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SellerDiscoverySource extends Model
{
    protected $fillable = [
        'source_type',
        'source_label',
        'state',
        'city',
        'seller_category',
        'business_type',
        'keywords',
        'max_results',
        'results_found',
        'leads_saved',
        'duplicates_skipped',
        'status',
        'error_message',
        'api_metadata',
        'requested_by',
    ];

    protected function casts(): array
    {
        return [
            'max_results' => 'integer',
            'results_found' => 'integer',
            'leads_saved' => 'integer',
            'duplicates_skipped' => 'integer',
            'api_metadata' => 'array',
        ];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function leads(): HasMany
    {
        return $this->hasMany(SellerLead::class, 'discovery_source_id');
    }
}
