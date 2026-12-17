<?php

namespace App\Jobs;

use App\Models\Delivery;
use App\Services\DiscordEmbedConfig;
use App\Services\Publishers\PublisherManager;
use App\Services\PublishResult;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class DeliverPost implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Number of attempts before the delivery is marked as failed.
     */
    public int $tries = 3;

    /**
     * Seconds to wait before retrying: 30s, then 3 minutes.
     *
     * @var array<int, int>
     */
    public array $backoff = [30, 180];

    public int $timeout = 45;

    public function __construct(public int $deliveryId) {}

    public function handle(PublisherManager $publishers): void
    {
        $delivery = Delivery::with(['post', 'connection'])->find($this->deliveryId);

        if (! $delivery || $delivery->status === Delivery::STATUS_DELIVERED) {
            return;
        }

        $delivery->increment('attempts');
        $delivery->refresh();

        $connection = $delivery->connection;

        if (! $connection || ! $connection->is_active) {
            $delivery->update([
                'status' => Delivery::STATUS_FAILED,
                'error_message' => 'The connection was removed or disabled before delivery.',
            ]);

            return;
        }

        if ($delivery->post && $delivery->post->isPaused()) {
            $delivery->update([
                'status' => Delivery::STATUS_FAILED,
                'error_message' => 'The post was paused before delivery.',
            ]);

            return;
        }

        try {
            $publisher = $publishers->for($delivery->platform);
            $result = $delivery->platform === 'discord'
                ? $publisher->publish(
                    $connection,
                    $delivery->content,
                    $delivery->post
                        ? DiscordEmbedConfig::forDelivery($delivery->discord_embed ?? [], $delivery->post, $delivery)
                        : ($delivery->discord_embed ?? []),
                )
                : $publisher->publish($connection, $delivery->content);
        } catch (Throwable $e) {
            $result = PublishResult::failure($e->getMessage());
        }

        if ($result->ok) {
            $delivery->update([
                'status' => Delivery::STATUS_DELIVERED,
                'response_code' => $result->status,
                'response_body' => $result->body !== '' ? Str::limit($result->body, 4000) : null,
                'error_message' => null,
                'delivered_at' => now(),
            ]);

            return;
        }

        $delivery->update([
            'response_code' => $result->status ?: null,
            'response_body' => $result->body !== '' ? Str::limit($result->body, 4000) : null,
            'error_message' => Str::limit((string) ($result->error ?? 'Delivery failed'), 1000),
        ]);

        // Throwing lets the queue retry with backoff; failed() marks it failed.
        throw new RuntimeException($result->error ?? 'Delivery failed');
    }

    public function failed(?Throwable $e): void
    {
        $delivery = Delivery::find($this->deliveryId);

        if (! $delivery || $delivery->status === Delivery::STATUS_DELIVERED) {
            return;
        }

        $delivery->update([
            'status' => Delivery::STATUS_FAILED,
            'error_message' => Str::limit(
                $e?->getMessage() ?? $delivery->error_message ?? 'Delivery failed',
                1000,
            ),
        ]);
    }
}
