<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CrmLead extends Model
{
    use SoftDeletes;

    public const STAGES = ['new', 'contacted', 'qualified', 'proposal_sent', 'negotiation', 'won', 'lost'];

    protected $fillable = [
        'lead_code',
        'owner_scope',
        'vendor_profile_id',
        'assigned_to',
        'customer_user_id',
        'contact_name',
        'company_name',
        'email',
        'phone',
        'city',
        'source',
        'stage',
        'priority',
        'estimated_value',
        'expected_close_date',
        'next_followup_at',
        'last_contacted_at',
        'tags',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'estimated_value' => 'float',
            'expected_close_date' => 'date',
            'next_followup_at' => 'datetime',
            'last_contacted_at' => 'datetime',
            'tags' => 'array',
        ];
    }

    public function vendorProfile(): BelongsTo
    {
        return $this->belongsTo(VendorProfile::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function customerUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_user_id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(CrmActivity::class)->latest();
    }
}
