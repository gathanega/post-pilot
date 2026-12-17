<?php

namespace Tests\Feature;

use App\Models\Connection;
use App\Models\User;
use App\Services\DiscordEmbedConfig;
use App\Services\Publishers\DiscordPublisher;
use App\Services\Publishers\XPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PublisherTest extends TestCase
{
    use RefreshDatabase;

    private function connection(string $platform, array $credentials, bool $active = true): Connection
    {
        $user = User::factory()->create();

        return $user->connections()->create([
            'name' => 'Publisher target',
            'platform' => $platform,
            'credentials' => $credentials,
            'is_active' => $active,
        ]);
    }

    public function test_discord_publisher_posts_embed_content_with_safe_mentions(): void
    {
        Http::fake([
            'https://discord.com/api/webhooks/123/abc' => Http::response('', 204),
        ]);

        $connection = $this->connection('discord', [
            'webhook_url' => 'https://discord.com/api/webhooks/123/abc',
        ]);

        $result = (new DiscordPublisher)->publish($connection, '  Hello @everyone  ');

        $this->assertTrue($result->ok);
        $this->assertSame(204, $result->status);
        $this->assertNull($result->error);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://discord.com/api/webhooks/123/abc'
                && $request->method() === 'POST'
                && $request->hasHeader('Accept', 'application/json')
                && $request['embeds'][0]['description'] === 'Hello @everyone'
                && $request['embeds'][0]['color'] === hexdec('5865F2')
                && $request['allowed_mentions'] === ['parse' => []];
        });
    }

    public function test_discord_publisher_maps_every_configured_embed_field_into_the_webhook_payload(): void
    {
        Http::fake([
            'https://discord.com/api/webhooks/123/abc' => Http::response('', 204),
        ]);

        $connection = $this->connection('discord', [
            'webhook_url' => 'https://discord.com/api/webhooks/123/abc',
        ]);
        $config = [
            'title' => 'Weekly market update',
            'color' => '#10b981',
            'image_url' => 'https://example.com/market.jpg',
            'footer' => 'Posted with PostPilot',
        ];

        $result = (new DiscordPublisher)->publish($connection, "Line one\nLine two", $config);

        $this->assertTrue($result->ok);
        $this->assertSame(204, $result->status);
        Http::assertSent(function ($request) {
            $embed = $request['embeds'][0];

            return $embed['title'] === 'Weekly market update'
                && $embed['description'] === "Line one\nLine two"
                && $embed['color'] === hexdec('10B981')
                && $embed['image'] === ['url' => 'https://example.com/market.jpg']
                && $embed['footer'] === ['text' => 'Posted with PostPilot']
                && $request['allowed_mentions'] === ['parse' => []]
                && ! isset($request['content']);
        });
    }

    public function test_discord_embed_config_uses_the_same_preview_and_payload_mapping(): void
    {
        $config = [
            'title' => "  Weekly\nmarket  ",
            'color' => '#10b981',
            'image_url' => 'https://example.com/market.jpg',
            'footer' => '  Posted with PostPilot  ',
        ];

        $normalized = DiscordEmbedConfig::normalize($config);
        $payload = DiscordEmbedConfig::payload("Line one\nLine two", $normalized);

        $this->assertSame('Weekly market', $normalized['title']);
        $this->assertSame('Posted with PostPilot', $normalized['footer']);
        $this->assertSame('Weekly market', $payload['embeds'][0]['title']);
        $this->assertSame("Line one\nLine two", $payload['embeds'][0]['description']);
        $this->assertSame(DiscordEmbedConfig::colorToInt($normalized['color']), $payload['embeds'][0]['color']);
        $this->assertSame(['url' => $normalized['image_url']], $payload['embeds'][0]['image']);
        $this->assertSame(['text' => $normalized['footer']], $payload['embeds'][0]['footer']);
    }

    public function test_discord_embed_supports_status_layout_fields_and_thumbnail(): void
    {
        $config = [
            'title' => 'Message Delivery Status',
            'description' => 'Discord channel not found or doesn\'t have access.',
            'configuration' => 'Spam Mchem - 3',
            'status' => 'Channel Not Found',
            'total_sent' => '123',
            'delay' => "Base: 7700s\n+ Random: 422s (100-1000s)\n= Total: 8122s",
            'additional_info' => 'No permission to send messages to this channel',
            'performance' => 'Time: ✅ 878ms\nData: 📊 497 B',
            'color' => '#10B981',
            'thumbnail_url' => 'https://example.com/logo.png',
        ];

        $payload = DiscordEmbedConfig::payload("Preview line one\nPreview line two", $config);
        $embed = $payload['embeds'][0];

        $this->assertSame('Discord channel not found or doesn\'t have access.', $embed['description']);
        $this->assertSame([
            ['name' => 'Configuration', 'value' => 'Spam Mchem - 3', 'inline' => true],
            ['name' => 'Status', 'value' => 'Channel Not Found', 'inline' => true],
            ['name' => 'Total Sent', 'value' => '123', 'inline' => true],
            ['name' => 'Delay', 'value' => "Base: 7700s\n+ Random: 422s (100-1000s)\n= Total: 8122s", 'inline' => false],
            ['name' => 'Message Preview', 'value' => "Preview line one\nPreview line two", 'inline' => false],
            ['name' => 'Additional Info', 'value' => 'No permission to send messages to this channel', 'inline' => false],
            ['name' => 'Performance', 'value' => 'Time: ✅ 878ms\nData: 📊 497 B', 'inline' => false],
        ], $embed['fields']);
        $this->assertSame(['url' => 'https://example.com/logo.png'], $embed['thumbnail']);
    }

    public function test_discord_embed_splits_long_message_preview_into_valid_field_chunks(): void
    {
        $content = str_repeat('x', 2200);
        $payload = DiscordEmbedConfig::payload($content, ['status' => 'Ready']);
        $previewFields = array_values(array_filter(
            $payload['embeds'][0]['fields'],
            fn ($field) => str_starts_with($field['name'], 'Message Preview'),
        ));

        $this->assertCount(3, $previewFields);
        $this->assertSame(1024, mb_strlen($previewFields[0]['value']));
        $this->assertSame(1024, mb_strlen($previewFields[1]['value']));
        $this->assertSame(152, mb_strlen($previewFields[2]['value']));
        $this->assertSame($content, implode('', array_column($previewFields, 'value')));
    }

    public function test_discord_publisher_reports_api_errors(): void
    {
        Http::fake([
            'https://discord.com/api/webhooks/123/abc' => Http::response([
                'message' => 'Unknown Webhook',
                'code' => 10015,
            ], 404),
        ]);

        $connection = $this->connection('discord', [
            'webhook_url' => 'https://discord.com/api/webhooks/123/abc',
        ]);

        $result = (new DiscordPublisher)->publish($connection, 'Hello');

        $this->assertFalse($result->ok);
        $this->assertSame(404, $result->status);
        $this->assertStringContainsString('Unknown Webhook', (string) $result->error);
        $this->assertStringContainsString('10015', $result->body);
    }

    public function test_discord_publisher_rejects_invalid_stored_url_without_sending_http(): void
    {
        Http::fake();

        $connection = $this->connection('discord', [
            'webhook_url' => 'https://evil.example/api/webhooks/123/abc',
        ]);

        $result = (new DiscordPublisher)->publish($connection, 'Hello');

        $this->assertFalse($result->ok);
        $this->assertStringContainsString('invalid', strtolower((string) $result->error));
        Http::assertNothingSent();
    }

    public function test_discord_publisher_rejects_content_over_2000_characters_without_http(): void
    {
        Http::fake();

        $connection = $this->connection('discord', [
            'webhook_url' => 'https://discord.com/api/webhooks/123/abc',
        ]);

        $result = (new DiscordPublisher)->publish($connection, str_repeat('a', 2001));

        $this->assertFalse($result->ok);
        $this->assertStringContainsString('too long', strtolower((string) $result->error));
        Http::assertNothingSent();
    }

    public function test_x_publisher_posts_text_with_bearer_token(): void
    {
        Http::fake([
            'https://api.x.com/2/tweets' => Http::response([
                'data' => ['id' => '555', 'text' => 'Hello X'],
            ], 201),
        ]);

        $connection = $this->connection('x', ['access_token' => 'super-secret-token']);

        $result = (new XPublisher)->publish($connection, '  Hello X  ');

        $this->assertTrue($result->ok);
        $this->assertSame(201, $result->status);
        $this->assertStringContainsString('"id":"555"', $result->body);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.x.com/2/tweets'
                && $request->method() === 'POST'
                && $request->hasHeader('Authorization', 'Bearer super-secret-token')
                && $request->hasHeader('Accept', 'application/json')
                && $request['text'] === 'Hello X';
        });
    }

    public function test_x_publisher_reports_api_errors(): void
    {
        Http::fake([
            'https://api.x.com/2/tweets' => Http::response([
                'title' => 'Forbidden',
                'detail' => 'You are not permitted to perform this action.',
                'type' => 'about:blank',
            ], 403),
        ]);

        $connection = $this->connection('x', ['access_token' => 'super-secret-token']);

        $result = (new XPublisher)->publish($connection, 'Hello X');

        $this->assertFalse($result->ok);
        $this->assertSame(403, $result->status);
        $this->assertStringContainsString('HTTP 403', (string) $result->error);
        $this->assertStringContainsString('not permitted', (string) $result->error);
        $this->assertStringContainsString('Forbidden', $result->body);
    }

    public function test_x_publisher_rejects_missing_token_and_long_content_without_http(): void
    {
        Http::fake();

        $missing = $this->connection('x', ['access_token' => '']);
        $result = (new XPublisher)->publish($missing, 'Hello');
        $this->assertFalse($result->ok);
        $this->assertStringContainsString('missing', strtolower((string) $result->error));

        $connection = $this->connection('x', ['access_token' => 'super-secret-token']);
        $result = (new XPublisher)->publish($connection, str_repeat('a', 281));
        $this->assertFalse($result->ok);
        $this->assertStringContainsString('too long', strtolower((string) $result->error));

        $result = (new XPublisher)->publish($connection, '   ');
        $this->assertFalse($result->ok);
        $this->assertStringContainsString('empty', strtolower((string) $result->error));

        Http::assertNothingSent();
    }
}
