<?php

namespace Tests\Unit;

use App\Services\Publishers\DiscordPublisher;
use PHPUnit\Framework\TestCase;

class DiscordWebhookUrlTest extends TestCase
{
    public function test_accepts_official_discord_webhook_urls(): void
    {
        $valid = [
            'https://discord.com/api/webhooks/123456789012345678/AbCdEfGhIjKlMnOpQrStUvWxYz-1234',
            'https://discord.com/api/v10/webhooks/123456789012345678/AbCdEfGhIjKlMnOpQrStUvWxYz-1234',
            'https://discordapp.com/api/webhooks/123/abc',
            'https://discordapp.com/api/v6/webhooks/123/abc',
            'https://ptb.discord.com/api/webhooks/123/abc',
            'https://canary.discord.com/api/webhooks/123/abc',
            'https://DISCORD.COM/api/webhooks/123/abc',
            'https://discord.com/api/webhooks/123/abc?wait=true',
        ];

        foreach ($valid as $url) {
            $this->assertTrue(DiscordPublisher::isValidWebhookUrl($url), "Should accept {$url}");
        }
    }

    public function test_rejects_non_official_or_malformed_webhook_urls(): void
    {
        $invalid = [
            'http://discord.com/api/webhooks/123/abc',
            'https://evil.example/api/webhooks/123/abc',
            'https://discord.com.evil.example/api/webhooks/123/abc',
            'https://discord.com@evil.example/api/webhooks/123/abc',
            'https://discord.com/api/webhooks/abc/abc',
            'https://discord.com/api/webhooks/123',
            'https://discord.com/api/webhooks/123/abc/extra',
            'https://discord.com:8443/api/webhooks/123/abc',
            'https://user:pass@discord.com/api/webhooks/123/abc',
            'https://discord.com/api/webhooks/123/abc#fragment',
            'https://discord.com/channels/123/456',
            'https://discord.com/api/v10/channels/123',
            'javascript:alert(1)',
            'not a url',
            '',
        ];

        foreach ($invalid as $url) {
            $this->assertFalse(DiscordPublisher::isValidWebhookUrl($url), "Should reject {$url}");
        }
    }
}
