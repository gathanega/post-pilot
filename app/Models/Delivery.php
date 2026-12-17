<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Delivery extends Model
{
    public const STATUS_QUEUED = 'queued';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'post_id',
        'connection_id',
        'platform',
        'connection_name',
        'content',
        'discord_embed',
        'status',
        'attempts',
        'response_code',
        'response_body',
        'error_message',
        'scheduled_for',
        'delivered_at',
    ];

    protected function casts(): array
    {
        return [
            'delivered_at' => 'datetime',
            'scheduled_for' => 'datetime',
            'attempts' => 'integer',
            'response_code' => 'integer',
            'discord_embed' => 'array',
        ];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(Connection::class);
    }

    public function platformLabel(): string
    {
        return match ($this->platform) {
            Connection::PLATFORM_DISCORD => 'Discord',
            Connection::PLATFORM_X => 'X (Twitter)',
            default => ucfirst((string) $this->platform),
        };
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_QUEUED => 'Queued',
            self::STATUS_DELIVERED => 'Delivered',
            self::STATUS_FAILED => 'Failed',
            default => ucfirst((string) $this->status),
        };
    }
}
