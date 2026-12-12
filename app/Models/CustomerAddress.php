<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerAddress extends Model
{
    protected $fillable = [
        'user_id',
        'label',
        'recipient_name',
        'phone',
        'address_line_1',
        'address_line_2',
        'landmark',
        'city',
        'state',
        'pincode',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Enforce per-field character limits and automatically split long Address Line 1 strings
     * (> $limit chars) across Address Line 1 and Address Line 2 at clean word/comma boundaries.
     *
     * @return array{address_line_1: string, address_line_2: ?string}
     */
    public static function normalizeAddressLines(?string $line1, ?string $line2 = null, int $limit = 100): array
    {
        $clean1 = trim((string) preg_replace('/\s+/', ' ', (string) $line1));
        $clean2 = trim((string) preg_replace('/\s+/', ' ', (string) $line2));

        if ($clean1 === '') {
            return [
                'address_line_1' => '',
                'address_line_2' => $clean2 !== '' ? mb_substr($clean2, 0, $limit) : null,
            ];
        }

        if (mb_strlen($clean1) <= $limit) {
            return [
                'address_line_1' => $clean1,
                'address_line_2' => $clean2 !== '' ? mb_substr($clean2, 0, $limit) : null,
            ];
        }

        $slice = mb_substr($clean1, 0, $limit);
        $commaPos = mb_strrpos($slice, ',');
        $spacePos = mb_strrpos($slice, ' ');
        $splitAt = ($commaPos !== false && $commaPos >= 35)
            ? $commaPos
            : (($spacePos !== false && $spacePos >= 35) ? $spacePos : $limit);

        $part1 = rtrim(trim(mb_substr($clean1, 0, $splitAt)), ', ');
        $overflow = ltrim(trim(mb_substr($clean1, $splitAt)), ', ');
        $merged2 = trim(implode(', ', array_filter([$overflow, $clean2], fn ($v) => $v !== '')));

        return [
            'address_line_1' => mb_substr($part1, 0, $limit),
            'address_line_2' => $merged2 !== '' ? mb_substr($merged2, 0, $limit) : null,
        ];
    }
}
