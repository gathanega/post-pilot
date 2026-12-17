<?php

namespace Tests\Unit;

use App\Models\Post;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

class PostModelTest extends TestCase
{
    public function test_interval_label_formats_minutes_hours_and_days(): void
    {
        $cases = [
            [null, 'once', 'One-time'],
            [60, 'recurring', 'Every 1 minute'],
            [300, 'recurring', 'Every 5 minutes'],
            [3600, 'recurring', 'Every 1 hour'],
            [7200, 'recurring', 'Every 2 hours'],
            [86400, 'recurring', 'Every 1 day'],
            [172800, 'recurring', 'Every 2 days'],
            [5400, 'recurring', 'Every 90 minutes'],
        ];

        foreach ($cases as [$seconds, $type, $expected]) {
            $post = new Post(['schedule_type' => $type, 'interval_seconds' => $seconds]);
            $this->assertSame($expected, $post->intervalLabel(), "Failed for {$seconds} seconds");
        }
    }

    public function test_remaining_runs_handles_unlimited_and_completed_posts(): void
    {
        $this->assertNull((new Post(['max_runs' => null, 'runs_count' => 99]))->remainingRuns());
        $this->assertSame(3, (new Post(['max_runs' => 5, 'runs_count' => 2]))->remainingRuns());
        $this->assertSame(0, (new Post(['max_runs' => 5, 'runs_count' => 5]))->remainingRuns());
        $this->assertSame(0, (new Post(['max_runs' => 5, 'runs_count' => 8]))->remainingRuns());
    }

    public function test_next_run_after_adds_interval_and_bounded_random_offset(): void
    {
        $from = Carbon::parse('2026-12-18 12:00:00', 'UTC');

        $fixed = new Post([
            'schedule_type' => Post::TYPE_RECURRING,
            'interval_seconds' => 3600,
            'random_offset_seconds' => 0,
        ]);
        $this->assertTrue($fixed->nextRunAfter($from)->equalTo($from->copy()->addHour()));

        $jittered = new Post([
            'schedule_type' => Post::TYPE_RECURRING,
            'interval_seconds' => 600,
            'random_offset_seconds' => 120,
        ]);

        for ($i = 0; $i < 25; $i++) {
            $next = $jittered->nextRunAfter($from);
            $this->assertTrue($next->greaterThanOrEqualTo($from->copy()->addSeconds(600)));
            $this->assertTrue($next->lessThanOrEqualTo($from->copy()->addSeconds(720)));
            // The original instant must not be mutated.
            $this->assertTrue($from->equalTo(Carbon::parse('2026-12-18 12:00:00', 'UTC')));
        }
    }

    public function test_status_and_type_helpers(): void
    {
        $post = new Post(['status' => Post::STATUS_ACTIVE, 'schedule_type' => Post::TYPE_RECURRING]);

        $this->assertTrue($post->isActive());
        $this->assertFalse($post->isPaused());
        $this->assertFalse($post->isCompleted());
        $this->assertTrue($post->isRecurring());
        $this->assertFalse($post->isOnce());
    }
}
