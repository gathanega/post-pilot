<?php

namespace Tests\Feature;

use App\Jobs\DeliverPost;
use App\Models\Connection;
use App\Models\Delivery;
use App\Models\Post;
use App\Models\User;
use App\Services\PostRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ServerlessTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function makeConnection(User $user, string $platform, string $name): Connection
    {
        return $user->connections()->create([
            'name' => $name,
            'platform' => $platform,
            'credentials' => $platform === 'x'
                ? ['access_token' => 'x-secret-token']
                : ['webhook_url' => 'https://discord.com/api/webhooks/123456789012345678/Token-xyz'],
            'is_active' => true,
        ]);
    }

    public function test_cron_tick_requires_the_configured_secret(): void
    {
        config(['services.cron.secret' => 'super-secret-cron-token']);

        $this->post('/cron/tick')->assertUnauthorized();
        $this->post('/cron/tick', [], ['Authorization' => 'Bearer wrong-token'])->assertUnauthorized();

        config(['services.cron.secret' => null]);
        $this->post('/cron/tick', [], ['Authorization' => 'Bearer '])->assertUnauthorized();
    }

    public function test_cron_tick_dispatches_due_posts_when_authorized(): void
    {
        Queue::fake();
        config(['services.cron.secret' => 'super-secret-cron-token']);

        $user = User::factory()->create();
        $connection = $this->makeConnection($user, 'discord', 'Announcements');

        $post = $user->posts()->create([
            'content' => 'Due body',
            'status' => Post::STATUS_ACTIVE,
            'schedule_type' => Post::TYPE_ONCE,
            'scheduled_at' => now()->subMinute(),
            'max_runs' => 1,
            'runs_count' => 0,
            'next_run_at' => now()->subMinute(),
        ]);
        $post->connections()->sync([$connection->id]);

        $this->postJson('/cron/tick', [], ['Authorization' => 'Bearer super-secret-cron-token'])
            ->assertOk()
            ->assertJson(['ok' => true, 'deliveries' => 1]);

        $this->assertDatabaseHas('deliveries', ['post_id' => $post->id, 'status' => Delivery::STATUS_QUEUED]);
        $this->assertSame(Post::STATUS_COMPLETED, $post->fresh()->status);
        Queue::assertPushed(DeliverPost::class, 1);
    }

    public function test_stylesheet_is_served_through_laravel(): void
    {
        $this->get('/css/app.css')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/css; charset=UTF-8');
    }

    public function test_sync_queue_delivery_failures_do_not_abort_remaining_deliveries(): void
    {
        $user = User::factory()->create();
        $discord = $this->makeConnection($user, 'discord', 'Broken channel');
        $x = $this->makeConnection($user, 'x', 'Healthy account');

        $post = $user->posts()->create([
            'content' => 'Inline delivery body',
            'status' => Post::STATUS_ACTIVE,
            'schedule_type' => Post::TYPE_RECURRING,
            'scheduled_at' => now()->subMinute(),
            'interval_seconds' => 3600,
            'max_runs' => null,
            'runs_count' => 0,
            'next_run_at' => now()->subMinute(),
        ]);
        $post->connections()->sync([$discord->id, $x->id]);

        Http::fake([
            'discord.com/*' => Http::response(['message' => 'Invalid Webhook Token'], 401),
            'api.x.com/*' => Http::response(['data' => ['id' => 'tweet-1']], 201),
        ]);

        $count = app(PostRunner::class)->runNow($post);

        $this->assertSame(2, $count);
        $this->assertDatabaseHas('deliveries', [
            'post_id' => $post->id,
            'connection_id' => $discord->id,
            'status' => Delivery::STATUS_FAILED,
            'attempts' => 1,
            'response_code' => 401,
        ]);
        $this->assertDatabaseHas('deliveries', [
            'post_id' => $post->id,
            'connection_id' => $x->id,
            'status' => Delivery::STATUS_DELIVERED,
            'attempts' => 1,
            'response_code' => 201,
        ]);
    }
}
