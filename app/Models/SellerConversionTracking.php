<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SellerConversionTracking extends Model
{
    protected $table = 'seller_conversion_tracking';

    protected $fillable = [
        'seller_lead_id',
        'email_campaign_id',
        'user_id',
        'vendor_profile_id',
        'attribution_code',
        'status',
        'clicked_at',
        'registered_at',
        'converted_at',
    ];

    protected function casts(): array
    {
        return [
            'clicked_at' => 'datetime',
            'registered_at' => 'datetime',
            'converted_at' => 'datetime',
        ];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(SellerLead::class, 'seller_lead_id');
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(EmailCampaign::class, 'email_campaign_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function vendorProfile(): BelongsTo
    {
        return $this->belongsTo(VendorProfile::class);
    }
}
