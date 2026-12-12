<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Sanctum\PersonalAccessToken;

class FirebasePushDevice extends Model
{
    protected $fillable = ['user_id', 'personal_access_token_id', 'platform', 'configuration_id', 'installation_hash', 'installation_id'];

    protected $hidden = ['installation_id', 'installation_hash'];

    protected function casts(): array
    {
        return ['installation_id' => 'encrypted'];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(PersonalAccessToken::class, 'personal_access_token_id');
    }
}
