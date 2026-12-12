<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class SellerLead extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'lead_code',
        'discovery_source_id',
        'category_id',
        'source_channel',
        'business_name',
        'owner_name',
        'business_email',
        'normalized_email',
        'public_phone',
        'normalized_phone',
        'website_url',
        'normalized_domain',
        'dedupe_fingerprint',
        'business_address',
        'city',
        'state',
        'pincode',
        'product_category',
        'business_type',
        'business_description',
        'ai_summary',
        'ai_identified_products',
        'discovery_source_url',
        'discovered_at',
        'email_verification_status',
        'contact_permission_status',
        'invitation_status',
        'registration_status',
        'admin_notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'ai_identified_products' => 'array',
            'discovered_at' => 'datetime',
        ];
    }

    public static function normalizeEmail(?string $email): ?string
    {
        $clean = strtolower(trim((string) $email));
        return ($clean !== '' && filter_var($clean, FILTER_VALIDATE_EMAIL)) ? $clean : null;
    }

    public static function normalizeDomain(?string $url): ?string
    {
        $raw = trim((string) $url);
        if ($raw === '') {
            return null;
        }
        if (! str_starts_with(strtolower($raw), 'http://') && ! str_starts_with(strtolower($raw), 'https://')) {
            $raw = 'https://' . $raw;
        }
        $host = strtolower((string) parse_url($raw, PHP_URL_HOST));
        $host = preg_replace('/^www\./', '', $host) ?: '';

        return $host !== '' ? $host : null;
    }

    public static function normalizePhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?: '';
        if (strlen($digits) > 10 && str_starts_with($digits, '91')) {
            $digits = substr($digits, -10);
        }

        return strlen($digits) >= 8 ? $digits : null;
    }

    public static function buildFingerprint(string $businessName, ?string $city = null, ?string $state = null, ?string $domain = null): string
    {
        $cleanName = preg_replace('/[^a-z0-9]/', '', strtolower($businessName)) ?: strtolower($businessName);
        $cleanCity = preg_replace('/[^a-z0-9]/', '', strtolower((string) $city)) ?: '';
        $cleanState = preg_replace('/[^a-z0-9]/', '', strtolower((string) $state)) ?: '';

        return hash('sha256', implode('|', [$cleanName, $cleanCity, $cleanState, (string) $domain]));
    }

    public function discoverySource(): BelongsTo
    {
        return $this->belongsTo(SellerDiscoverySource::class, 'discovery_source_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function permissions(): HasMany
    {
        return $this->hasMany(SellerContactPermission::class, 'seller_lead_id');
    }

    public function verifications(): HasMany
    {
        return $this->hasMany(SellerEmailVerification::class, 'seller_lead_id');
    }

    public function latestVerification(): HasOne
    {
        return $this->hasOne(SellerEmailVerification::class, 'seller_lead_id')->latestOfMany();
    }

    public function aiGenerations(): HasMany
    {
        return $this->hasMany(AiEmailGeneration::class, 'seller_lead_id');
    }

    public function campaignRecipients(): HasMany
    {
        return $this->hasMany(EmailCampaignRecipient::class, 'seller_lead_id');
    }

    public function emailLogs(): HasMany
    {
        return $this->hasMany(EmailLog::class, 'seller_lead_id');
    }

    public function conversionTracking(): HasOne
    {
        return $this->hasOne(SellerConversionTracking::class, 'seller_lead_id')->latestOfMany();
    }

    public function isOutreachEligible(): bool
    {
        if (! $this->normalized_email) {
            return false;
        }
        if ($this->email_verification_status !== 'verified') {
            return false;
        }
        if (! in_array($this->contact_permission_status, ['eligible_b2b', 'explicit_consent'], true)) {
            return false;
        }

        return ! EmailUnsubscribe::where('normalized_email', $this->normalized_email)->exists();
    }
}
