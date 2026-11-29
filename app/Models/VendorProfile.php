<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class VendorProfile extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'vendor_code',
        'full_name',
        'business_name',
        'business_type',
        'email',
        'mobile_number',
        'business_address',
        'city',
        'state',
        'pincode',
        'gstin',
        'pan_number',
        'profile_image',
        'business_logo',
        'approval_status',
        'kyc_status',
        'rejection_reason',
        'reviewed_by',
        'reviewed_at',
        'email_verified',
        'mobile_verified',
        'verification_code',
        'bank_account_name',
        'bank_account_number',
        'bank_ifsc',
        'upi_id',
    ];

    protected $hidden = ['verification_code'];

    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
            'email_verified' => 'boolean',
            'mobile_verified' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function kycDocuments(): HasMany
    {
        return $this->hasMany(VendorKycDocument::class);
    }

    public function shop(): HasOne
    {
        return $this->hasOne(Shop::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function vendorOrders(): HasMany
    {
        return $this->hasMany(VendorOrder::class);
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(VendorPayout::class);
    }

    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    public function socialPosts(): HasMany
    {
        return $this->hasMany(SocialPost::class);
    }

    public function socialShareAnalytics(): HasMany
    {
        return $this->hasMany(SocialShareAnalytic::class);
    }

    public function socialPublishLogs(): HasMany
    {
        return $this->hasMany(SocialPublishLog::class);
    }

    public function isApproved(): bool
    {
        return $this->approval_status === 'approved';
    }
}
