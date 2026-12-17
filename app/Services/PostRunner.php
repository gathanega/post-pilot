<?php

namespace App\Services;

use App\Jobs\DeliverPost;
use App\Models\Delivery;
use App\Models\Post;
use Illuminate\Support\Facades\DB;
use Throwable;

class PostRunner
{
    /**
     * Claim and dispatch every post that is due, advancing its schedule.
     *
     * @return int number of deliveries queued
     */
    public function dispatchDuePosts(): int
    {
        $dueIds = Post::due()->pluck('id');
        $deliveries = 0;

        foreach ($dueIds as $id) {
            $deliveries += $this->runDuePost((int) $id);
        }

        return $deliveries;
    }

    /**
     * Run a due post inside a locked transaction so overlapping scheduler
     * ticks cannot dispatch it twice.
     */
    public function runDuePost(int $postId): int
    {
        $queued = [];

        DB::transaction(function () use ($postId, &$queued) {
            $post = Post::query()
                ->whereKey($postId)
                ->where('status', Post::STATUS_ACTIVE)
                ->whereNotNull('next_run_at')
                ->where('next_run_at', '<=', now())
                ->lockForUpdate()
                ->first();

            if (! $post) {
                return;
            }

            $queued = $this->createDeliveries($post);
            $this->advance($post);
        });

        foreach ($queued as $delivery) {
            $this->dispatchDelivery($delivery);
        }

        return count($queued);
    }

    /**
     * Publish a post immediately to its active connections without changing
     * its schedule.
     */
    public function runNow(Post $post): int
    {
        $queued = $this->createDeliveries($post);

        $post->forceFill(['last_run_at' => now()])->save();

        foreach ($queued as $delivery) {
            $this->dispatchDelivery($delivery);
        }

        return count($queued);
    }

    /**
     * Queue a delivery. When the sync queue driver is active (Vercel
     * serverless), the job runs inline; a failed attempt has already been
     * recorded by DeliverPost::failed(), so the exception must not abort the
     * remaining deliveries or the scheduler tick.
     */
    private function dispatchDelivery(Delivery $delivery): void
    {
        try {
            DeliverPost::dispatch($delivery->id);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Create one queued delivery per active connection of the post.
     *
     * @return array<int, Delivery>
     */
    public function createDeliveries(Post $post): array
    {
        $connections = $post->connections()
            ->where('connections.is_active', true)
            ->where('connections.user_id', $post->user_id)
            ->get();

        $deliveries = [];

        foreach ($connections as $connection) {
            $deliveries[] = Delivery::create([
                'post_id' => $post->id,
                'connection_id' => $connection->id,
                'platform' => $connection->platform,
                'connection_name' => $connection->name,
                'content' => $post->content,
                'discord_embed' => $connection->platform === 'discord' ? $post->discord_embed : null,
                'status' => Delivery::STATUS_QUEUED,
                'scheduled_for' => now(),
            ]);
        }

        return $deliveries;
    }

    /**
     * Advance a post after a scheduled run.
     */
    public function advance(Post $post): void
    {
        $runs = $post->runs_count + 1;
        $finished = $post->isOnce()
            || ($post->max_runs !== null && $runs >= $post->max_runs);

        if ($finished) {
            $post->forceFill([
                'runs_count' => $runs,
                'last_run_at' => now(),
                'status' => Post::STATUS_COMPLETED,
                'next_run_at' => null,
            ])->save();

            return;
        }

        $post->forceFill([
            'runs_count' => $runs,
            'last_run_at' => now(),
            'next_run_at' => $post->nextRunAfter(now()),
        ])->save();
    }
}
