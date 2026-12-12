<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FirebasePushSetting extends Model
{
    public const PLATFORMS = ['web', 'android', 'ios'];

    protected $hidden = ['service_account'];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'clients' => 'array',
            'service_account' => 'encrypted:array',
        ];
    }

    public function configurationId(string $platform): ?string
    {
        $client = $this->clients[$platform] ?? null;

        if (! $this->enabled || ! $client) {
            return null;
        }

        return hash('sha256', json_encode([$this->project_id, $platform, $client], JSON_THROW_ON_ERROR));
    }
}
