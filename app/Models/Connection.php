<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Connection extends Model
{
    public const PLATFORM_DISCORD = 'discord';

    public const PLATFORM_X = 'x';

    public const PLATFORMS = [self::PLATFORM_DISCORD, self::PLATFORM_X];

    protected $fillable = ['user_id', 'name', 'platform', 'credentials', 'is_active'];

    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return [
            'credentials' => 'encrypted:array',
            'is_active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function posts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class);
    }

    public function platformLabel(): string
    {
        return match ($this->platform) {
            self::PLATFORM_DISCORD => 'Discord',
            self::PLATFORM_X => 'X (Twitter)',
            default => ucfirst($this->platform),
        };
    }

    /**
     * A safe, masked representation of the stored credential for display.
     */
    public function maskedSecret(): string
    {
        $credentials = $this->credentials ?? [];

        if ($this->platform === self::PLATFORM_DISCORD) {
            $url = (string) ($credentials['webhook_url'] ?? '');
            if ($url === '') {
                return '—';
            }
            $tail = substr($url, -14);

            return '…'.$tail;
        }

        $token = (string) ($credentials['access_token'] ?? '');

        return $token === '' ? '—' : '…'.substr($token, -6);
    }
}
