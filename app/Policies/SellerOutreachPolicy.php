<?php

namespace App\Policies;

use App\Models\User;

class SellerOutreachPolicy
{
    public function manageOutreach(User $user): bool
    {
        return $user->hasRole('super_admin');
    }

    public function approveCampaigns(User $user): bool
    {
        return $user->hasRole('super_admin');
    }
}
