<?php

namespace Tests\Feature;

use App\Jobs\DeliverPost;
use App\Models\Connection;
use App\Models\Delivery;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PostTest extends TestCase
{
    use RefreshDatabase;

    private function makeConnection(User $user, string $platform = 'discord', bool $active = true, string $name = 'Target'): Connection
    {
        static $counter = 0;
        $counter++;

        return $user->connections()->create([
            'name' => $name.' '.$counter,
            'platform' => $platform,
            'credentials' => $platform === 'x'
                ? ['access_token' => 'x-token-'.$counter.'-secret']
                : ['webhook_url' => 'https://discord.com/api/webhooks/123456789012345678/HookToken'.$counter.'-abc'],
            'is_active' => $active,
        ]);
    }

    private function makePost(User $user, array $overrides = [], array $connectionIds = []): Post
    {
        $post = $user->posts()->create(array_merge([
            'content' => 'Scheduled post content',
            'status' => Post::STATUS_ACTIVE,
            'schedule_type' => Post::TYPE_ONCE,
            'scheduled_at' => now()->addHour(),
            'interval_seconds' => null,
            'random_offset_seconds' => 0,
            'max_runs' => 1,
            'runs_count' => 0,
            'next_run_at' => now()->addHour(),
        ], $overrides));

        if ($connectionIds !== []) {
            $post->connections()->sync($connectionIds);
        }

        return $post;
    }

    public function test_user_can_schedule_a_one_time_post_in_the_future(): void
    {
        $user = User::factory()->create();
        $connection = $this->makeConnection($user);
        $when = now()->addHours(2)->startOfSecond();

        $response = $this->actingAs($user)->post('/posts', [
            'content' => '  Hello Discord!  ',
            'connection_ids' => [$connection->id],
            'schedule_mode' => 'once',
            'scheduled_at' => $when->format('Y-m-d\TH:i'),
            'scheduled_at_utc' => $when->toIso8601String(),
        ]);

        $post = Post::firstOrFail();
        $response->assertRedirect(route('posts.show', $post))->assertSessionHas('status');

        $this->assertSame($user->id, $post->user_id);
        $this->assertSame('Hello Discord!', $post->content);
        $this->assertSame(Post::STATUS_ACTIVE, $post->status);
        $this->assertSame(Post::TYPE_ONCE, $post->schedule_type);
        $this->assertSame(1, $post->max_runs);
        $this->assertTrue($post->scheduled_at->equalTo($when));
        $this->assertTrue($post->next_run_at->equalTo($when));
        $this->assertSame([$connection->id], $post->connections->pluck('id')->all());
    }

    public function test_user_can_save_and_edit_discord_embed_settings(): void
    {
        $user = User::factory()->create();
        $connection = $this->makeConnection($user, 'discord');
        $when = now()->addHours(2)->toIso8601String();
        $embed = [
            'title' => 'Message Delivery Status',
            'description' => 'Discord channel not found or doesn\'t have access.',
            'configuration' => 'Spam Mchem - 3',
            'status' => 'Channel Not Found',
            'total_sent' => '123',
            'delay' => 'Base: 7700s',
            'additional_info' => 'No permission to send messages to this channel',
            'performance' => 'Time: ✅ 878ms',
            'color' => '#10B981',
            'image_url' => 'https://example.com/market.jpg',
            'thumbnail_url' => 'https://example.com/logo.png',
            'footer' => 'Posted with PostPilot',
        ];

        $this->actingAs($user)->post('/posts', [
            'content' => 'Discord embed body',
            'discord_embed' => $embed,
            'connection_ids' => [$connection->id],
            'schedule_mode' => 'once',
            'scheduled_at_utc' => $when,
        ])->assertSessionHasNoErrors();

        $post = Post::firstOrFail();
        $this->assertSame($embed, $post->discord_embed);

        $this->actingAs($user)->get("/posts/{$post->id}/edit")
            ->assertOk()
            ->assertSee('Discord embed appearance')
            ->assertSee('Message Delivery Status')
            ->assertSee('Target 2')
            ->assertSee('https://example.com/market.jpg')
            ->assertSee('https://example.com/logo.png')
            ->assertSee('Posted with PostPilot')
            ->assertSee('discord-embed-preview')
            ->assertDontSee('name="discord_embed[status]"');

        $updated = [
            'title' => 'Updated title',
            'description' => null,
            'configuration' => null,
            'status' => null,
            'total_sent' => null,
            'delay' => null,
            'additional_info' => null,
            'performance' => null,
            'color' => '#F43F5E',
            'image_url' => '',
            'thumbnail_url' => '',
            'footer' => 'New footer',
        ];

        $this->actingAs($user)->put("/posts/{$post->id}", [
            'content' => 'Discord embed body updated',
            'discord_embed' => $updated,
            'connection_ids' => [$connection->id],
            'schedule_mode' => 'once',
            'scheduled_at_utc' => now()->addDay()->toIso8601String(),
        ])->assertSessionHasNoErrors();

        $this->assertSame([
            'title' => 'Updated title',
            'description' => null,
            'configuration' => null,
            'status' => null,
            'total_sent' => null,
            'delay' => null,
            'additional_info' => null,
            'performance' => null,
            'color' => '#F43F5E',
            'image_url' => null,
            'thumbnail_url' => null,
            'footer' => 'New footer',
        ], $post->fresh()->discord_embed);
    }

    public function test_discord_embed_image_requires_https_and_color_must_be_hex(): void
    {
        $user = User::factory()->create();
        $connection = $this->makeConnection($user);
        $payload = [
            'content' => 'Discord embed body',
            'connection_ids' => [$connection->id],
            'schedule_mode' => 'immediate',
            'discord_embed' => [
                'color' => 'red',
                'image_url' => 'http://example.com/image.jpg',
                'thumbnail_url' => 'http://example.com/logo.png',
            ],
        ];

        $this->actingAs($user)->post('/posts', $payload)
            ->assertSessionHasErrors(['discord_embed.color', 'discord_embed.image_url', 'discord_embed.thumbnail_url']);

        $this->assertDatabaseCount('posts', 0);
    }

    public function test_user_can_schedule_an_immediate_post_without_a_time(): void
    {
        $user = User::factory()->create();
        $connection = $this->makeConnection($user);

        $this->actingAs($user)->post('/posts', [
            'content' => 'Publish me now',
            'connection_ids' => [$connection->id],
            'schedule_mode' => 'immediate',
        ])->assertRedirect();

        $post = Post::firstOrFail();
        $this->assertSame(Post::TYPE_ONCE, $post->schedule_type);
        $this->assertSame(Post::STATUS_ACTIVE, $post->status);
        $this->assertNotNull($post->next_run_at);
        $this->assertTrue($post->next_run_at->lessThanOrEqualTo(now()->addSecond()));
    }

    public function test_user_can_schedule_a_recurring_post_with_interval_offset_and_max_runs(): void
    {
        $user = User::factory()->create();
        $connection = $this->makeConnection($user, 'x');
        $when = now()->addHour()->startOfSecond();

        $this->actingAs($user)->post('/posts', [
            'content' => 'Recurring X post',
            'connection_ids' => [$connection->id],
            'schedule_mode' => 'recurring',
            'scheduled_at' => $when->format('Y-m-d\TH:i'),
            'scheduled_at_utc' => $when->toIso8601String(),
            'interval_value' => 2,
            'interval_unit' => 'hours',
            'random_offset_seconds' => 90,
            'max_runs' => 5,
        ])->assertRedirect();

        $post = Post::firstOrFail();
        $this->assertSame(Post::TYPE_RECURRING, $post->schedule_type);
        $this->assertSame(7200, $post->interval_seconds);
        $this->assertSame(90, $post->random_offset_seconds);
        $this->assertSame(5, $post->max_runs);
        $this->assertSame(0, $post->runs_count);
        $this->assertTrue($post->next_run_at->equalTo($when));
    }

    public function test_recurring_post_without_max_runs_is_unlimited(): void
    {
        $user = User::factory()->create();
        $connection = $this->makeConnection($user);

        $this->actingAs($user)->post('/posts', [
            'content' => 'Unlimited every minute',
            'connection_ids' => [$connection->id],
            'schedule_mode' => 'recurring',
            'scheduled_at_utc' => now()->addMinutes(5)->toIso8601String(),
            'interval_value' => 1,
            'interval_unit' => 'minutes',
            'random_offset_seconds' => 0,
            'max_runs' => '',
        ])->assertRedirect();

        $post = Post::firstOrFail();
        $this->assertNull($post->max_runs);
        $this->assertSame(60, $post->interval_seconds);
        $this->assertSame(0, $post->random_offset_seconds);
    }

    public function test_random_offset_must_be_smaller_than_the_interval(): void
    {
        $user = User::factory()->create();
        $connection = $this->makeConnection($user);

        $this->actingAs($user)->post('/posts', [
            'content' => 'Too much jitter',
            'connection_ids' => [$connection->id],
            'schedule_mode' => 'recurring',
            'scheduled_at_utc' => now()->addHour()->toIso8601String(),
            'interval_value' => 1,
            'interval_unit' => 'minutes',
            'random_offset_seconds' => 60,
        ])->assertSessionHasErrors('random_offset_seconds');

        $this->assertDatabaseCount('posts', 0);
    }

    public function test_scheduled_time_must_be_in_the_future(): void
    {
        $user = User::factory()->create();
        $connection = $this->makeConnection($user);

        $this->actingAs($user)->post('/posts', [
            'content' => 'Too late',
            'connection_ids' => [$connection->id],
            'schedule_mode' => 'once',
            'scheduled_at' => now()->subMinute()->format('Y-m-d\TH:i'),
            'scheduled_at_utc' => now()->subMinute()->toIso8601String(),
        ])->assertSessionHasErrors('scheduled_at');

        $this->actingAs($user)->post('/posts', [
            'content' => 'No time at all',
            'connection_ids' => [$connection->id],
            'schedule_mode' => 'once',
        ])->assertSessionHasErrors('scheduled_at');

        $this->assertDatabaseCount('posts', 0);
    }

    public function test_content_must_fit_the_strictest_selected_platform_limit(): void
    {
        $user = User::factory()->create();
        $x = $this->makeConnection($user, 'x');
        $discord = $this->makeConnection($user, 'discord');

        $base = [
            'connection_ids' => [$x->id],
            'schedule_mode' => 'immediate',
        ];

        // X: 280 characters is the maximum.
        $this->actingAs($user)->post('/posts', $base + ['content' => str_repeat('a', 281)])
            ->assertSessionHasErrors('content');
        $this->assertDatabaseCount('posts', 0);

        $this->actingAs($user)->post('/posts', $base + ['content' => str_repeat('a', 280)])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('posts', 1);

        // Discord: 2000 characters is the maximum.
        $this->actingAs($user)->post('/posts', [
            'content' => str_repeat('b', 2001),
            'connection_ids' => [$discord->id],
            'schedule_mode' => 'immediate',
        ])->assertSessionHasErrors('content');

        $this->actingAs($user)->post('/posts', [
            'content' => str_repeat('b', 2000),
            'connection_ids' => [$discord->id],
            'schedule_mode' => 'immediate',
        ])->assertSessionHasNoErrors();

        // Discord + X together: the stricter X limit applies.
        $this->actingAs($user)->post('/posts', [
            'content' => str_repeat('c', 281),
            'connection_ids' => [$x->id, $discord->id],
            'schedule_mode' => 'immediate',
        ])->assertSessionHasErrors('content');

        $this->assertDatabaseCount('posts', 2);
    }

    public function test_post_requires_at_least_one_owned_connection(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $own = $this->makeConnection($user);
        $foreign = $this->makeConnection($other);

        $this->actingAs($user)->post('/posts', [
            'content' => 'No targets',
            'schedule_mode' => 'immediate',
        ])->assertSessionHasErrors('connection_ids');

        $this->actingAs($user)->post('/posts', [
            'content' => 'Someone else’s target',
            'connection_ids' => [$foreign->id],
            'schedule_mode' => 'immediate',
        ])->assertSessionHasErrors('connection_ids.0');

        $this->actingAs($user)->post('/posts', [
            'content' => 'Mixed targets',
            'connection_ids' => [$own->id, $foreign->id],
            'schedule_mode' => 'immediate',
        ])->assertSessionHasErrors('connection_ids.1');

        $this->assertDatabaseCount('posts', 0);
    }

    public function test_user_can_update_own_post_and_change_its_schedule(): void
    {
        $user = User::factory()->create();
        $first = $this->makeConnection($user, 'discord', true, 'First');
        $second = $this->makeConnection($user, 'x', true, 'Second');
        $post = $this->makePost($user, [], [$first->id]);
        $when = now()->addDay()->startOfSecond();

        $this->actingAs($user)->put("/posts/{$post->id}", [
            'content' => 'Updated content',
            'connection_ids' => [$second->id],
            'schedule_mode' => 'recurring',
            'scheduled_at_utc' => $when->toIso8601String(),
            'interval_value' => 3,
            'interval_unit' => 'days',
            'random_offset_seconds' => 30,
            'max_runs' => 10,
        ])->assertRedirect(route('posts.show', $post));

        $post->refresh();
        $this->assertSame('Updated content', $post->content);
        $this->assertSame(Post::TYPE_RECURRING, $post->schedule_type);
        $this->assertSame(259200, $post->interval_seconds);
        $this->assertSame(30, $post->random_offset_seconds);
        $this->assertSame(10, $post->max_runs);
        $this->assertTrue($post->next_run_at->equalTo($when));
        $this->assertSame([$second->id], $post->connections->pluck('id')->all());
    }

    public function test_max_runs_on_update_must_exceed_runs_already_completed(): void
    {
        $user = User::factory()->create();
        $connection = $this->makeConnection($user);
        $post = $this->makePost($user, [
            'schedule_type' => Post::TYPE_RECURRING,
            'interval_seconds' => 3600,
            'max_runs' => 10,
            'runs_count' => 4,
            'next_run_at' => now()->addHour(),
        ], [$connection->id]);

        $this->actingAs($user)->put("/posts/{$post->id}", [
            'content' => 'Still running',
            'connection_ids' => [$connection->id],
            'schedule_mode' => 'recurring',
            'scheduled_at_utc' => now()->addHour()->toIso8601String(),
            'interval_value' => 1,
            'interval_unit' => 'hours',
            'random_offset_seconds' => 0,
            'max_runs' => 4,
        ])->assertSessionHasErrors('max_runs');

        $this->assertSame(10, $post->fresh()->max_runs);
    }

    public function test_user_can_pause_and_resume_and_run_post_now(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $active = $this->makeConnection($user, 'discord', true, 'Active');
        $disabled = $this->makeConnection($user, 'x', false, 'Disabled');
        $nextRun = now()->addHours(3)->startOfSecond();
        $post = $this->makePost($user, ['next_run_at' => $nextRun, 'scheduled_at' => $nextRun], [$active->id, $disabled->id]);

        // Pause then resume keeps the future next run.
        $this->actingAs($user)->post("/posts/{$post->id}/pause")->assertRedirect();
        $this->assertSame(Post::STATUS_PAUSED, $post->fresh()->status);

        // Run now is rejected while paused.
        $this->actingAs($user)->post("/posts/{$post->id}/run-now")->assertSessionHas('error');
        $this->assertDatabaseCount('deliveries', 0);
        Queue::assertNothingPushed();

        $this->actingAs($user)->post("/posts/{$post->id}/resume")->assertRedirect();
        $post->refresh();
        $this->assertSame(Post::STATUS_ACTIVE, $post->status);
        $this->assertTrue($post->next_run_at->equalTo($nextRun));

        // Run now queues only the active connection and leaves the schedule intact.
        $this->actingAs($user)->post("/posts/{$post->id}/run-now")->assertRedirect();

        $delivery = Delivery::firstOrFail();
        $this->assertSame($post->id, $delivery->post_id);
        $this->assertSame($active->id, $delivery->connection_id);
        $this->assertSame('discord', $delivery->platform);
        $this->assertSame($active->name, $delivery->connection_name);
        $this->assertSame($post->content, $delivery->content);
        $this->assertSame(Delivery::STATUS_QUEUED, $delivery->status);
        $this->assertNotNull($delivery->scheduled_for);

        Queue::assertPushed(DeliverPost::class, fn ($job) => $job->deliveryId === $delivery->id);

        $post->refresh();
        $this->assertSame(Post::STATUS_ACTIVE, $post->status);
        $this->assertSame(0, $post->runs_count);
        $this->assertTrue($post->next_run_at->equalTo($nextRun));
        $this->assertNotNull($post->last_run_at);
    }

    public function test_run_now_without_active_connections_returns_an_error(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $disabled = $this->makeConnection($user, 'discord', false);
        $post = $this->makePost($user, [], [$disabled->id]);

        $this->actingAs($user)->post("/posts/{$post->id}/run-now")->assertSessionHas('error');

        $this->assertDatabaseCount('deliveries', 0);
        Queue::assertNothingPushed();
    }

    public function test_post_pages_render_for_owner(): void
    {
        $user = User::factory()->create();
        $connection = $this->makeConnection($user, 'discord', true, 'Announcements');
        $post = $this->makePost($user, [
            'content' => 'A very unique scheduled post body',
            'schedule_type' => Post::TYPE_RECURRING,
            'interval_seconds' => 3600,
            'random_offset_seconds' => 45,
            'max_runs' => 7,
        ], [$connection->id]);

        $post->deliveries()->create([
            'connection_id' => $connection->id,
            'platform' => 'discord',
            'connection_name' => $connection->name,
            'content' => $post->content,
            'status' => Delivery::STATUS_QUEUED,
        ]);

        $this->actingAs($user)->get('/posts')
            ->assertOk()
            ->assertSee('A very unique scheduled post body')
            ->assertSee('Announcements');

        $this->actingAs($user)->get('/posts?status=active')->assertOk()->assertSee('A very unique scheduled post body');
        $this->actingAs($user)->get('/posts?status=completed')->assertOk()->assertDontSee('A very unique scheduled post body');

        $this->actingAs($user)->get('/posts/create')
            ->assertOk()
            ->assertSee('New scheduled post')
            ->assertSee('https://media.discordapp.net/attachments/1249724973258506333/1299891787560652861/standard.gif', false)
            ->assertSee('https://media.discordapp.net/attachments/1287071520300208138/1312626375215153192/Logotoko.jpg', false)
            ->assertSee('Announcements');

        $this->actingAs($user)->get("/posts/{$post->id}")
            ->assertOk()
            ->assertSee('A very unique scheduled post body')
            ->assertSee('Every 1 hour')
            ->assertSee('0–45 seconds after each interval')
            ->assertSee('Delivery history');

        $this->actingAs($user)->get("/posts/{$post->id}/edit")
            ->assertOk()
            ->assertSee('Edit post')
            ->assertSee('A very unique scheduled post body');
    }

    public function test_post_index_page_2_pagination_renders(): void
    {
        $user = User::factory()->create();

        for ($i = 1; $i <= 12; $i++) {
            $this->makePost($user, ['content' => 'Paginated post '.$i]);
        }

        $this->actingAs($user)->get('/posts')->assertOk()->assertSee('Showing 1–10 of 12');
        $this->actingAs($user)->get('/posts?page=2')->assertOk()->assertSee('Showing 11–12 of 12')->assertSee('Paginated post 12');
    }

    public function test_user_can_delete_own_post_and_its_deliveries(): void
    {
        $user = User::factory()->create();
        $connection = $this->makeConnection($user);
        $post = $this->makePost($user, [], [$connection->id]);
        $delivery = $post->deliveries()->create([
            'connection_id' => $connection->id,
            'platform' => 'discord',
            'connection_name' => $connection->name,
            'content' => $post->content,
            'status' => Delivery::STATUS_QUEUED,
        ]);

        $this->actingAs($user)->delete("/posts/{$post->id}")->assertRedirect(route('posts.index'));

        $this->assertDatabaseMissing('posts', ['id' => $post->id]);
        $this->assertDatabaseMissing('deliveries', ['id' => $delivery->id]);
    }

    public function test_user_cannot_view_or_modify_another_users_post(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $connection = $this->makeConnection($owner);
        $post = $this->makePost($owner, ['content' => 'Owner private post'], [$connection->id]);

        $this->actingAs($intruder)->get("/posts/{$post->id}")->assertForbidden();
        $this->actingAs($intruder)->get("/posts/{$post->id}/edit")->assertForbidden();
        $this->actingAs($intruder)->put("/posts/{$post->id}", [
            'content' => 'Hacked',
            'connection_ids' => [$connection->id],
            'schedule_mode' => 'immediate',
        ])->assertForbidden();
        $this->actingAs($intruder)->post("/posts/{$post->id}/pause")->assertForbidden();
        $this->actingAs($intruder)->post("/posts/{$post->id}/resume")->assertForbidden();
        $this->actingAs($intruder)->post("/posts/{$post->id}/run-now")->assertForbidden();
        $this->actingAs($intruder)->delete("/posts/{$post->id}")->assertForbidden();

        $this->assertDatabaseHas('posts', ['id' => $post->id, 'content' => 'Owner private post']);
        $this->actingAs($intruder)->get('/posts')->assertOk()->assertDontSee('Owner private post');
    }
}
