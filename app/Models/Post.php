<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Post extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_PAUSED = 'paused';

    public const STATUS_COMPLETED = 'completed';

    public const TYPE_ONCE = 'once';

    public const TYPE_RECURRING = 'recurring';

    protected $fillable = [
        'user_id',
        'content',
        'discord_embed',
        'status',
        'schedule_type',
        'scheduled_at',
        'interval_seconds',
        'random_offset_seconds',
        'max_runs',
        'runs_count',
        'next_run_at',
        'last_run_at',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'next_run_at' => 'datetime',
            'last_run_at' => 'datetime',
            'discord_embed' => 'array',
            'interval_seconds' => 'integer',
            'random_offset_seconds' => 'integer',
            'max_runs' => 'integer',
            'runs_count' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function connections(): BelongsToMany
    {
        return $this->belongsToMany(Connection::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }

    /**
     * Posts whose next run is due now.
     */
    public function scopeDue(Builder $query): Builder
    {
        return $query
            ->where('status', self::STATUS_ACTIVE)
            ->whereNotNull('next_run_at')
            ->where('next_run_at', '<=', now());
    }

    public function isRecurring(): bool
    {
        return $this->schedule_type === self::TYPE_RECURRING;
    }

    public function isOnce(): bool
    {
        return $this->schedule_type === self::TYPE_ONCE;
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isPaused(): bool
    {
        return $this->status === self::STATUS_PAUSED;
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function intervalLabel(): string
    {
        if ($this->isOnce() || ! $this->interval_seconds) {
            return 'One-time';
        }

        $seconds = $this->interval_seconds;
        if ($seconds % 86400 === 0) {
            $value = intdiv($seconds, 86400);

            return 'Every '.$value.' '.($value === 1 ? 'day' : 'days');
        }
        if ($seconds % 3600 === 0) {
            $value = intdiv($seconds, 3600);

            return 'Every '.$value.' '.($value === 1 ? 'hour' : 'hours');
        }
        $value = intdiv($seconds, 60);

        return 'Every '.$value.' '.($value === 1 ? 'minute' : 'minutes');
    }

    public function remainingRuns(): ?int
    {
        if ($this->max_runs === null) {
            return null;
        }

        return max(0, $this->max_runs - $this->runs_count);
    }

    /**
     * Compute the next run timestamp after a run happened at $from.
     */
    public function nextRunAfter(Carbon $from): Carbon
    {
        $seconds = (int) ($this->interval_seconds ?: 60);
        $offset = $this->random_offset_seconds > 0
            ? random_int(0, $this->random_offset_seconds)
            : 0;

        return $from->copy()->addSeconds($seconds + $offset);
    }
}
