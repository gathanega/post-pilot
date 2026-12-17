<?php

namespace Tests\Feature;

use App\Jobs\DeliverPost;
use App\Models\Connection;
use App\Models\Delivery;
use App\Models\Post;
use App\Models\User;
use App\Services\PostRunner;
use App\Services\Publishers\PublisherManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

class DeliveryTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function makeConnection(User $user, string $platform = 'discord', bool $active = true, string $name = 'Destination'): Connection
    {
        static $counter = 0;
        $counter++;

        return $user->connections()->create([
            'name' => $name.' '.$counter,
            'platform' => $platform,
            'credentials' => $platform === 'x'
                ? ['access_token' => 'x-secret-token-'.$counter]
                : ['webhook_url' => 'https://discord.com/api/webhooks/123456789012345678/Token'.$counter.'-xyz'],
            'is_active' => $active,
        ]);
    }

    private function makePost(User $user, array $overrides = [], array $connectionIds = []): Post
    {
        $post = $user->posts()->create(array_merge([
            'content' => 'Scheduled body',
            'status' => Post::STATUS_ACTIVE,
            'schedule_type' => Post::TYPE_ONCE,
            'scheduled_at' => now()->subMinute(),
            'interval_seconds' => null,
            'random_offset_seconds' => 0,
            'max_runs' => 1,
            'runs_count' => 0,
            'next_run_at' => now()->subMinute(),
        ], $overrides));

        if ($connectionIds !== []) {
            $post->connections()->sync($connectionIds);
        }

        return $post;
    }

    private function makeDelivery(Post $post, Connection $connection, array $overrides = []): Delivery
    {
        return Delivery::create(array_merge([
            'post_id' => $post->id,
            'connection_id' => $connection->id,
            'platform' => $connection->platform,
            'connection_name' => $connection->name,
            'content' => $post->content,
            'status' => Delivery::STATUS_QUEUED,
            'scheduled_for' => now(),
        ], $overrides));
    }

    public function test_command_queues_only_due_active_posts_and_completes_one_time_posts(): void
    {
        Queue::fake();
        Carbon::setTestNow('2026-12-18 12:00:00');

        $user = User::factory()->create();
        $connection = $this->makeConnection($user);

        $due = $this->makePost($user, [
            'content' => 'Due once',
            'next_run_at' => now()->subSeconds(10),
        ], [$connection->id]);

        $future = $this->makePost($user, [
            'content' => 'Not due yet',
            'next_run_at' => now()->addMinutes(5),
        ], [$connection->id]);

        $paused = $this->makePost($user, [
            'content' => 'Paused post',
            'status' => Post::STATUS_PAUSED,
            'next_run_at' => now()->subMinute(),
        ], [$connection->id]);

        $this->artisan('posts:dispatch')
            ->expectsOutputToContain('Queued 1 deliverable(s).')
            ->assertSuccessful();

        $due->refresh();
        $this->assertSame(Post::STATUS_COMPLETED, $due->status);
        $this->assertSame(1, $due->runs_count);
        $this->assertNull($due->next_run_at);
        $this->assertTrue($due->last_run_at->equalTo(now()));

        $delivery = Delivery::firstOrFail();
        $this->assertSame($due->id, $delivery->post_id);
        $this->assertSame($connection->id, $delivery->connection_id);
        $this->assertSame('discord', $delivery->platform);
        $this->assertSame($connection->name, $delivery->connection_name);
        $this->assertSame('Due once', $delivery->content);
        $this->assertSame(Delivery::STATUS_QUEUED, $delivery->status);
        $this->assertTrue($delivery->scheduled_for->equalTo(now()));

        Queue::assertPushed(DeliverPost::class, 1);
        Queue::assertPushed(DeliverPost::class, fn (DeliverPost $job) => $job->deliveryId === $delivery->id);

        // Other posts stay untouched.
        $this->assertSame(Post::STATUS_ACTIVE, $future->fresh()->status);
        $this->assertSame(Post::STATUS_PAUSED, $paused->fresh()->status);

        // A second tick in the same minute must not queue the completed post again.
        $this->artisan('posts:dispatch')
            ->expectsOutputToContain('Queued 0 deliverable(s).')
            ->assertSuccessful();

        $this->assertDatabaseCount('deliveries', 1);
        Queue::assertPushed(DeliverPost::class, 1);
    }

    public function test_recurring_post_advances_interval_with_random_offset_window(): void
    {
        Queue::fake();
        Carbon::setTestNow('2026-12-18 12:00:00');

        $user = User::factory()->create();
        $connection = $this->makeConnection($user, 'x');

        $post = $this->makePost($user, [
            'content' => 'Recurring forever',
            'schedule_type' => Post::TYPE_RECURRING,
            'interval_seconds' => 3600,
            'random_offset_seconds' => 120,
            'max_runs' => null,
            'runs_count' => 2,
            'next_run_at' => now()->subSecond(),
        ], [$connection->id]);

        $this->artisan('posts:dispatch')->assertSuccessful();

        $post->refresh();
        $this->assertSame(Post::STATUS_ACTIVE, $post->status);
        $this->assertSame(3, $post->runs_count);
        $this->assertTrue($post->last_run_at->equalTo(now()));

        $earliest = now()->copy()->addSeconds(3600);
        $latest = now()->copy()->addSeconds(3720);
        $this->assertTrue($post->next_run_at->greaterThanOrEqualTo($earliest));
        $this->assertTrue($post->next_run_at->lessThanOrEqualTo($latest));
        $this->assertDatabaseCount('deliveries', 1);
        Queue::assertPushed(DeliverPost::class, 1);
    }

    public function test_recurring_post_completes_when_max_runs_is_reached(): void
    {
        Queue::fake();
        Carbon::setTestNow('2026-12-18 12:00:00');

        $user = User::factory()->create();
        $connection = $this->makeConnection($user);

        $post = $this->makePost($user, [
            'content' => 'Final scheduled run',
            'schedule_type' => Post::TYPE_RECURRING,
            'interval_seconds' => 60,
            'random_offset_seconds' => 15,
            'max_runs' => 2,
            'runs_count' => 1,
            'next_run_at' => now()->subSecond(),
        ], [$connection->id]);

        $this->artisan('posts:dispatch')->assertSuccessful();

        $post->refresh();
        $this->assertSame(Post::STATUS_COMPLETED, $post->status);
        $this->assertSame(2, $post->runs_count);
        $this->assertNull($post->next_run_at);
        $this->assertSame(0, $post->remainingRuns());
        $this->assertDatabaseCount('deliveries', 1);
    }

    public function test_dispatch_skips_posts_with_no_active_connections_but_still_advances_schedule(): void
    {
        Queue::fake();
        Carbon::setTestNow('2026-12-18 12:00:00');

        $user = User::factory()->create();
        $disabled = $this->makeConnection($user, 'discord', false);

        $post = $this->makePost($user, ['content' => 'No live targets'], [$disabled->id]);

        $this->artisan('posts:dispatch')
            ->expectsOutputToContain('Queued 0 deliverable(s).')
            ->assertSuccessful();

        $this->assertDatabaseCount('deliveries', 0);
        Queue::assertNothingPushed();
        $this->assertSame(Post::STATUS_COMPLETED, $post->fresh()->status);
        $this->assertSame(1, $post->fresh()->runs_count);
    }

    public function test_due_discord_post_is_delivered_end_to_end_with_sync_queue(): void
    {
        $this->assertSame('sync', config('queue.default'));

        Http::fake([
            'https://discord.com/api/webhooks/*' => Http::response('', 204),
        ]);

        $user = User::factory()->create();
        $connection = $this->makeConnection($user, 'discord', true, 'Announcements');
        $post = $this->makePost($user, ['content' => 'Hello Discord from PostPilot'], [$connection->id]);

        $this->artisan('posts:dispatch')->assertSuccessful();

        $delivery = Delivery::firstOrFail();
        $this->assertSame(Delivery::STATUS_DELIVERED, $delivery->status);
        $this->assertSame(1, $delivery->attempts);
        $this->assertSame(204, $delivery->response_code);
        $this->assertNull($delivery->error_message);
        $this->assertNotNull($delivery->delivered_at);
        $this->assertSame(Post::STATUS_COMPLETED, $post->fresh()->status);

        Http::assertSentCount(1);
        Http::assertSent(function ($request) use ($connection) {
            return $request->url() === $connection->credentials['webhook_url']
                && $request->method() === 'POST'
                && collect($request['embeds'][0]['fields'])->contains(fn ($field) => $field['name'] === 'Message Preview' && $field['value'] === 'Hello Discord from PostPilot')
                && $request['embeds'][0]['color'] === hexdec('5865F2')
                && $request['allowed_mentions'] === ['parse' => []];
        });
    }

    public function test_discord_embed_uses_live_delivery_count_status_and_post_delay(): void
    {
        Http::fake([
            'https://discord.com/api/webhooks/*' => Http::response('', 204),
        ]);

        $user = User::factory()->create();
        $connection = $this->makeConnection($user, 'discord', true, 'Announcements');
        $post = $this->makePost($user, [
            'content' => 'Recurring announcement',
            'schedule_type' => Post::TYPE_RECURRING,
            'interval_seconds' => 3600,
            'random_offset_seconds' => 120,
        ], [$connection->id]);

        $delivered = $this->makeDelivery($post, $connection, ['status' => Delivery::STATUS_DELIVERED]);
        $this->makeDelivery($post, $connection, ['status' => Delivery::STATUS_FAILED]);
        $current = $this->makeDelivery($post, $connection, ['discord_embed' => ['title' => 'Live card']]);

        (new DeliverPost($current->id))->handle(app(PublisherManager::class));

        Http::assertSent(function ($request) use ($connection) {
            $fields = collect($request['embeds'][0]['fields'])->keyBy('name');

            return $request['embeds'][0]['title'] === 'Live card'
                && $fields['Configuration']['value'] === $connection->name
                && $fields['Status']['value'] === 'Attempt 1 of 3'
                && $fields['Total Sent']['value'] === '1'
                && $fields['Delay']['value'] === "Base: 3600s\n+ Random: 0–120s\n= Total: 3600–3720s"
                && $fields['Message Preview']['value'] === 'Recurring announcement';
        });

        $this->assertSame(Delivery::STATUS_DELIVERED, $current->fresh()->status);
        $this->assertSame(Delivery::STATUS_DELIVERED, $delivered->fresh()->status);
    }

    public function test_run_now_snapshots_embed_config_and_delivers_it_to_discord(): void
    {
        config(['queue.default' => 'sync']);
        Http::fake([
            'https://discord.com/api/webhooks/*' => Http::response('', 204),
        ]);

        $user = User::factory()->create();
        $connection = $this->makeConnection($user, 'discord', true, 'Announcements');
        $embed = [
            'title' => 'Weekly market update',
            'color' => '#10B981',
            'image_url' => 'https://example.com/market.jpg',
            'footer' => 'Posted with PostPilot',
        ];
        $post = $this->makePost($user, [
            'content' => "Line one\nLine two",
            'discord_embed' => $embed,
        ], [$connection->id]);

        app(PostRunner::class)->runNow($post);

        $delivery = Delivery::firstOrFail();
        $this->assertSame($embed, $delivery->discord_embed);
        $this->assertSame(Delivery::STATUS_DELIVERED, $delivery->status);
        $this->assertSame(204, $delivery->response_code);
        Http::assertSent(function ($request) {
            $fields = collect($request['embeds'][0]['fields'])->keyBy('name');

            return $request['embeds'][0]['title'] === 'Weekly market update'
                && $fields['Message Preview']['value'] === "Line one\nLine two"
                && $request['embeds'][0]['image'] === ['url' => 'https://example.com/market.jpg']
                && $request['embeds'][0]['footer'] === ['text' => 'Posted with PostPilot'];
        });
    }

    public function test_job_delivers_an_x_post_and_records_the_response(): void
    {
        Http::fake([
            'https://api.x.com/2/tweets' => Http::response(['data' => ['id' => '9001', 'text' => 'Hello X from PostPilot']], 201),
        ]);

        $user = User::factory()->create();
        $connection = $this->makeConnection($user, 'x', true, 'Main X');
        $token = $connection->credentials['access_token'];
        $post = $this->makePost($user, ['content' => 'Hello X from PostPilot']);
        $delivery = $this->makeDelivery($post, $connection);

        (new DeliverPost($delivery->id))->handle(app(PublisherManager::class));

        $delivery->refresh();
        $this->assertSame(Delivery::STATUS_DELIVERED, $delivery->status);
        $this->assertSame(1, $delivery->attempts);
        $this->assertSame(201, $delivery->response_code);
        $this->assertStringContainsString('"id":"9001"', (string) $delivery->response_body);
        $this->assertNotNull($delivery->delivered_at);

        Http::assertSent(function ($request) use ($token) {
            return $request->url() === 'https://api.x.com/2/tweets'
                && $request->method() === 'POST'
                && $request->hasHeader('Authorization', 'Bearer '.$token)
                && $request['text'] === 'Hello X from PostPilot';
        });
    }

    public function test_job_records_failed_x_attempt_and_marks_it_failed(): void
    {
        Http::fake([
            'https://api.x.com/2/tweets' => Http::response([
                'title' => 'Too Many Requests',
                'detail' => 'Too Many Requests',
            ], 429),
        ]);

        $user = User::factory()->create();
        $connection = $this->makeConnection($user, 'x', true, 'Main X');
        $post = $this->makePost($user, ['content' => 'Rate limited tweet']);
        $delivery = $this->makeDelivery($post, $connection);
        $job = new DeliverPost($delivery->id);

        try {
            $job->handle(app(PublisherManager::class));
            $this->fail('Expected the job to throw so the queue can retry.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('X returned HTTP 429', $e->getMessage());
        }

        $delivery->refresh();
        // Still queued for a retry, with the failed attempt recorded.
        $this->assertSame(Delivery::STATUS_QUEUED, $delivery->status);
        $this->assertSame(1, $delivery->attempts);
        $this->assertSame(429, $delivery->response_code);
        $this->assertStringContainsString('X returned HTTP 429', (string) $delivery->error_message);
        $this->assertStringContainsString('Too Many Requests', (string) $delivery->response_body);
        $this->assertNull($delivery->delivered_at);

        $job->failed(new RuntimeException('X returned HTTP 429: Too Many Requests'));

        $delivery->refresh();
        $this->assertSame(Delivery::STATUS_FAILED, $delivery->status);
        $this->assertStringContainsString('HTTP 429', (string) $delivery->error_message);
    }

    public function test_failed_hook_does_not_overwrite_an_already_delivered_attempt(): void
    {
        Http::fake([
            'https://api.x.com/2/tweets' => Http::response(['data' => ['id' => '1']], 201),
        ]);

        $user = User::factory()->create();
        $connection = $this->makeConnection($user, 'x');
        $post = $this->makePost($user, ['content' => 'Delivered once']);
        $delivery = $this->makeDelivery($post, $connection);
        $job = new DeliverPost($delivery->id);

        $job->handle(app(PublisherManager::class));
        $job->failed(new RuntimeException('Late failure hook'));

        $delivery->refresh();
        $this->assertSame(Delivery::STATUS_DELIVERED, $delivery->status);
        $this->assertSame(1, $delivery->attempts);
        $this->assertNull($delivery->error_message);
    }

    public function test_job_fails_without_http_when_connection_is_disabled(): void
    {
        Http::fake();

        $user = User::factory()->create();
        $connection = $this->makeConnection($user, 'discord', false);
        $post = $this->makePost($user, ['content' => 'Disabled target']);
        $delivery = $this->makeDelivery($post, $connection);

        (new DeliverPost($delivery->id))->handle(app(PublisherManager::class));

        $delivery->refresh();
        $this->assertSame(Delivery::STATUS_FAILED, $delivery->status);
        $this->assertSame(1, $delivery->attempts);
        $this->assertStringContainsString('removed or disabled', (string) $delivery->error_message);
        Http::assertNothingSent();
    }

    public function test_job_fails_without_http_when_connection_was_deleted(): void
    {
        Http::fake();

        $user = User::factory()->create();
        $connection = $this->makeConnection($user, 'discord');
        $post = $this->makePost($user, ['content' => 'Deleted target']);
        $delivery = $this->makeDelivery($post, $connection);

        $connection->delete();

        (new DeliverPost($delivery->id))->handle(app(PublisherManager::class));

        $delivery->refresh();
        $this->assertSame(Delivery::STATUS_FAILED, $delivery->status);
        $this->assertSame(1, $delivery->attempts);
        $this->assertStringContainsString('removed or disabled', (string) $delivery->error_message);
        Http::assertNothingSent();
    }

    public function test_job_fails_without_http_when_post_is_paused(): void
    {
        Http::fake();

        $user = User::factory()->create();
        $connection = $this->makeConnection($user, 'x');
        $post = $this->makePost($user, ['content' => 'Paused before delivery', 'status' => Post::STATUS_PAUSED]);
        $delivery = $this->makeDelivery($post, $connection);

        (new DeliverPost($delivery->id))->handle(app(PublisherManager::class));

        $delivery->refresh();
        $this->assertSame(Delivery::STATUS_FAILED, $delivery->status);
        $this->assertStringContainsString('paused', (string) $delivery->error_message);
        Http::assertNothingSent();
    }

    public function test_deliveries_index_is_scoped_to_the_user_and_filterable(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $discord = $this->makeConnection($user, 'discord', true, 'My Discord');
        $x = $this->makeConnection($user, 'x', true, 'My X');
        $post = $this->makePost($user, ['content' => 'My deliverable post']);

        $this->makeDelivery($post, $discord, [
            'content' => 'My deliverable post',
            'status' => Delivery::STATUS_DELIVERED,
            'attempts' => 1,
            'response_code' => 204,
            'delivered_at' => now(),
        ]);
        $this->makeDelivery($post, $x, [
            'content' => 'My failing X post',
            'status' => Delivery::STATUS_FAILED,
            'attempts' => 3,
            'response_code' => 429,
            'error_message' => 'X returned HTTP 429: Too Many Requests',
        ]);

        $otherConnection = $this->makeConnection($other, 'discord', true, 'Other Discord');
        $otherPost = $this->makePost($other, ['content' => 'Secret other user post']);
        $this->makeDelivery($otherPost, $otherConnection, ['content' => 'Secret other user post']);

        $this->actingAs($user)->get('/deliveries')
            ->assertOk()
            ->assertSee('My Discord')
            ->assertSee('My X')
            ->assertSee('My deliverable post')
            ->assertSee('X returned HTTP 429: Too Many Requests')
            ->assertDontSee('Secret other user post')
            ->assertDontSee('Other Discord');

        $this->actingAs($user)->get('/deliveries?status=failed')
            ->assertOk()
            ->assertSee('My failing X post')
            ->assertDontSee('My deliverable post');

        $this->actingAs($user)->get('/deliveries?platform=x')
            ->assertOk()
            ->assertSee('My failing X post')
            ->assertDontSee('My deliverable post');

        $this->actingAs($user)->get('/deliveries?status=delivered&platform=discord')
            ->assertOk()
            ->assertSee('My deliverable post')
            ->assertDontSee('My failing X post');
    }

    public function test_deliveries_index_renders_empty_state(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/deliveries')
            ->assertOk()
            ->assertSee('No deliveries yet');
    }
}
