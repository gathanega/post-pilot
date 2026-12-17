<?php

namespace App\Services\Publishers;

use App\Models\Connection;
use App\Services\DiscordEmbedConfig;
use App\Services\PublishResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class DiscordPublisher implements Publisher
{
    public const MAX_LENGTH = 2000;

    private const ALLOWED_HOSTS = [
        'discord.com',
        'discordapp.com',
        'ptb.discord.com',
        'canary.discord.com',
    ];

    public function maxLength(): int
    {
        return self::MAX_LENGTH;
    }

    public function publish(Connection $connection, string $content, mixed $embedConfig = []): PublishResult
    {
        $url = (string) ($connection->credentials['webhook_url'] ?? '');

        if (! self::isValidWebhookUrl($url)) {
            return PublishResult::failure('Discord webhook URL is missing or invalid.');
        }

        $content = trim($content);

        if ($content === '') {
            return PublishResult::failure('Post content is empty.');
        }

        if (mb_strlen($content) > self::MAX_LENGTH) {
            return PublishResult::failure('Content is too long for Discord (max '.self::MAX_LENGTH.' characters).');
        }

        try {
            $response = Http::asJson()
                ->acceptJson()
                ->timeout(15)
                ->post($url, DiscordEmbedConfig::payload($content, $embedConfig));
        } catch (ConnectionException $e) {
            return PublishResult::failure('Could not reach Discord: '.$e->getMessage());
        } catch (Throwable $e) {
            return PublishResult::failure('Discord request failed: '.$e->getMessage());
        }

        if ($response->successful()) {
            return PublishResult::success($response->status(), $response->body());
        }

        $detail = $response->json('message') ?? Str::limit($response->body(), 300);

        return PublishResult::failure(
            'Discord returned HTTP '.$response->status().': '.$detail,
            $response->status(),
            $response->body(),
        );
    }

    /**
     * Only allow official Discord webhook endpoints over HTTPS.
     */
    public static function isValidWebhookUrl(string $url): bool
    {
        $parts = parse_url($url);

        if (! $parts || ($parts['scheme'] ?? '') !== 'https') {
            return false;
        }

        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
            return false;
        }

        if (isset($parts['port']) && $parts['port'] !== 443) {
            return false;
        }

        $host = strtolower($parts['host'] ?? '');

        if (! in_array($host, self::ALLOWED_HOSTS, true)) {
            return false;
        }

        $path = $parts['path'] ?? '';

        return (bool) preg_match('#^/api/(v\d+/)?webhooks/\d+/[\w-]+$#', $path);
    }
}
