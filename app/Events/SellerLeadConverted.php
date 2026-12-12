<?php

namespace App\Events;

use App\Models\User;
use App\Models\VendorProfile;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class SellerLeadConverted
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public User $user,
        public VendorProfile $vendorProfile,
        public string $stage = 'registered',
        public ?string $leadRef = null
    ) {}
}
