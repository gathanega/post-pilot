<?php

namespace App\Services;

use App\Models\Delivery;
use App\Models\Post;

/**
 * Single source of truth for the optional Discord embed appearance that is
 * configured per post: status fields, accent color, images, and footer text.
 *
 * The same helpers normalize form input, build the Discord webhook payload,
 * and seed the in-app preview, so what you see in PostPilot is what Discord
 * renders.
 */
final class DiscordEmbedConfig
{
    public const DEFAULT_COLOR = '#5865F2';

    public const TITLE_MAX = 256;

    public const FOOTER_MAX = 2048;

    public const IMAGE_URL_MAX = 2048;

    public const DESCRIPTION_MAX = 4096;

    public const FIELD_VALUE_MAX = 1024;

    /**
     * @return array<string, string> label => hex color
     */
    public static function presets(): array
    {
        return [
            'Blurple' => '#5865F2',
            'Ink' => '#111827',
            'Emerald' => '#10B981',
            'Amber' => '#F59E0B',
            'Rose' => '#F43F5E',
            'Violet' => '#8B5CF6',
            'Sky' => '#0EA5E9',
        ];
    }

    /**
     * Validation rules for the nested form input `discord_embed[...]`.
     *
     * @return array<string, array<int, string>>
     */
    public static function rules(): array
    {
        return [
            'discord_embed' => ['nullable', 'array'],
            'discord_embed.title' => ['nullable', 'string', 'max:'.self::TITLE_MAX],
            'discord_embed.description' => ['nullable', 'string', 'max:'.self::DESCRIPTION_MAX],
            'discord_embed.configuration' => ['nullable', 'string', 'max:256'],
            'discord_embed.status' => ['nullable', 'string', 'max:256'],
            'discord_embed.total_sent' => ['nullable', 'string', 'max:256'],
            'discord_embed.delay' => ['nullable', 'string', 'max:'.self::FIELD_VALUE_MAX],
            'discord_embed.additional_info' => ['nullable', 'string', 'max:'.self::FIELD_VALUE_MAX],
            'discord_embed.performance' => ['nullable', 'string', 'max:'.self::FIELD_VALUE_MAX],
            'discord_embed.color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'discord_embed.image_url' => ['nullable', 'string', 'max:'.self::IMAGE_URL_MAX, 'url:https'],
            'discord_embed.thumbnail_url' => ['nullable', 'string', 'max:'.self::IMAGE_URL_MAX, 'url:https'],
            'discord_embed.footer' => ['nullable', 'string', 'max:'.self::FOOTER_MAX],
        ];
    }

    /**
     * Validation messages with friendlier field names.
     *
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'discord_embed.color.regex' => 'Embed color must be a 6-digit hex color such as #5865F2.',
            'discord_embed.image_url.url' => 'Embed image URL must be a valid https:// URL.',
            'discord_embed.image_url.max' => 'Embed image URL may not be longer than '.self::IMAGE_URL_MAX.' characters.',
            'discord_embed.title.max' => 'Embed title may not be longer than '.self::TITLE_MAX.' characters.',
            'discord_embed.description.max' => 'Embed summary may not be longer than '.self::DESCRIPTION_MAX.' characters.',
            'discord_embed.footer.max' => 'Embed footer may not be longer than '.self::FOOTER_MAX.' characters.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'discord_embed.title' => 'embed title',
            'discord_embed.description' => 'embed summary',
            'discord_embed.configuration' => 'configuration label',
            'discord_embed.status' => 'status label',
            'discord_embed.total_sent' => 'total sent value',
            'discord_embed.delay' => 'delay details',
            'discord_embed.additional_info' => 'additional information',
            'discord_embed.performance' => 'performance details',
            'discord_embed.color' => 'embed color',
            'discord_embed.image_url' => 'embed image URL',
            'discord_embed.thumbnail_url' => 'embed thumbnail URL',
            'discord_embed.footer' => 'embed footer',
        ];
    }

    /**
     * Normalize arbitrary input into a safe, complete embed config.
     * Also acts as defense in depth for callers that bypass validation:
     * oversized values are truncated and unsafe values are dropped.
     *
     * @return array{title: ?string, description: ?string, configuration: ?string, status: ?string, total_sent: ?string, delay: ?string, additional_info: ?string, performance: ?string, color: string, image_url: ?string, thumbnail_url: ?string, footer: ?string}
     */
    public static function normalize(mixed $config): array
    {
        $config = is_array($config) ? $config : [];

        $title = self::singleLine($config['title'] ?? null, self::TITLE_MAX);
        $description = self::multiline($config['description'] ?? null, self::DESCRIPTION_MAX);
        $footer = self::singleLine($config['footer'] ?? null, self::FOOTER_MAX);
        $image = trim((string) ($config['image_url'] ?? ''));
        $image = $image !== '' && strlen($image) <= self::IMAGE_URL_MAX
            && preg_match('#^https://\S+$#i', $image) ? $image : null;
        $thumbnail = trim((string) ($config['thumbnail_url'] ?? ''));
        $thumbnail = $thumbnail !== '' && strlen($thumbnail) <= self::IMAGE_URL_MAX
            && preg_match('#^https://\S+$#i', $thumbnail) ? $thumbnail : null;

        $color = strtoupper(trim((string) ($config['color'] ?? '')));

        if (! preg_match('/^#[0-9A-F]{6}$/', $color)) {
            $color = self::DEFAULT_COLOR;
        }

        return [
            'title' => $title,
            'description' => $description,
            'configuration' => self::singleLine($config['configuration'] ?? null, 256),
            'status' => self::singleLine($config['status'] ?? null, 256),
            'total_sent' => self::singleLine($config['total_sent'] ?? null, 256),
            'delay' => self::multiline($config['delay'] ?? null, self::FIELD_VALUE_MAX),
            'additional_info' => self::multiline($config['additional_info'] ?? null, self::FIELD_VALUE_MAX),
            'performance' => self::multiline($config['performance'] ?? null, self::FIELD_VALUE_MAX),
            'color' => $color,
            'image_url' => $image,
            'thumbnail_url' => $thumbnail,
            'footer' => $footer,
        ];
    }

    /**
     * Value to persist: null when the user kept the default appearance.
     */
    public static function forStorage(mixed $config): ?array
    {
        $normalized = self::normalize($config);

        if ($normalized['title'] === null
            && $normalized['description'] === null
            && $normalized['configuration'] === null
            && $normalized['status'] === null
            && $normalized['total_sent'] === null
            && $normalized['delay'] === null
            && $normalized['additional_info'] === null
            && $normalized['performance'] === null
            && $normalized['footer'] === null
            && $normalized['image_url'] === null
            && $normalized['thumbnail_url'] === null
            && $normalized['color'] === self::DEFAULT_COLOR) {
            return null;
        }

        return $normalized;
    }

    /**
     * Build the Discord execute-webhook JSON body for a post.
     *
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public static function payload(string $content, mixed $config = []): array
    {
        $config = self::normalize($config);

        $structured = in_array(true, array_map(fn ($key) => $config[$key] !== null, [
            'description', 'configuration', 'status', 'total_sent', 'delay', 'additional_info', 'performance',
        ]), true);

        $embed = array_filter([
            'title' => $config['title'],
            'description' => $config['description'] ?? (! $structured ? trim($content) : null),
            'color' => self::colorToInt($config['color']),
        ], fn ($value) => $value !== null);

        $fields = [];
        foreach ([
            ['Configuration', $config['configuration'], true],
            ['Status', $config['status'], true],
            ['Total Sent', $config['total_sent'], true],
            ['Delay', $config['delay'], false],
            ['Message Preview', trim($content), false],
            ['Additional Info', $config['additional_info'], false],
            ['Performance', $config['performance'], false],
        ] as [$name, $value, $inline]) {
            if ($value !== null && $value !== '' && ($name !== 'Message Preview' || $structured)) {
                $chunks = $name === 'Message Preview'
                    ? mb_str_split($value, self::FIELD_VALUE_MAX)
                    : [mb_substr($value, 0, self::FIELD_VALUE_MAX)];

                foreach ($chunks as $index => $chunk) {
                    $fields[] = [
                        'name' => $index === 0 ? $name : $name.' (continued)',
                        'value' => $chunk,
                        'inline' => $inline,
                    ];
                }
            }
        }

        // Discord limits the combined textual content of one embed to 6,000
        // characters and each field value to 1,024 characters.
        $budget = max(0, 6000 - mb_strlen((string) ($embed['title'] ?? ''))
            - mb_strlen((string) ($embed['description'] ?? ''))
            - mb_strlen((string) ($config['footer'] ?? '')));
        foreach ($fields as &$field) {
            $remaining = max(0, $budget - mb_strlen($field['name']));
            $field['value'] = mb_substr($field['value'], 0, min(self::FIELD_VALUE_MAX, $remaining));
            $budget -= mb_strlen($field['name']) + mb_strlen($field['value']);
        }
        unset($field);
        $fields = array_values(array_filter($fields, fn ($field) => $field['value'] !== ''));

        if ($fields !== []) {
            $embed['fields'] = $fields;
        }

        if ($config['image_url'] !== null) {
            $embed['image'] = ['url' => $config['image_url']];
        }

        if ($config['thumbnail_url'] !== null) {
            $embed['thumbnail'] = ['url' => $config['thumbnail_url']];
        }

        if ($config['footer'] !== null) {
            $embed['footer'] = ['text' => $config['footer']];
        }

        return [
            'embeds' => [$embed],
            'allowed_mentions' => ['parse' => []],
        ];
    }

    /**
     * Add live delivery facts immediately before sending. These values are
     * not persisted in the reusable post appearance configuration.
     *
     * @return array<string, mixed>
     */
    public static function forDelivery(mixed $appearance, Post $post, Delivery $delivery): array
    {
        $config = self::normalize($appearance);
        $status = 'Attempt '.$delivery->attempts.' of 3';
        $config['configuration'] = self::singleLine($delivery->connection_name, 256);
        $config['status'] = $status;
        $successfulBefore = $post->deliveries()
            ->where('status', Delivery::STATUS_DELIVERED)
            ->count();
        $config['total_sent'] = (string) $successfulBefore;
        $config['delay'] = self::delayForPost($post);
        $previousError = $delivery->error_message
            ? 'Previous attempt'.($delivery->response_code ? ' HTTP '.$delivery->response_code : '').': '.$delivery->error_message
            : null;
        $config['additional_info'] = self::multiline($previousError, self::FIELD_VALUE_MAX);
        $config['performance'] = null;

        return $config;
    }

    public static function delayForPost(Post $post): string
    {
        if (! $post->isRecurring() || ! $post->interval_seconds) {
            return 'One-time post · no repeat delay';
        }

        $base = $post->interval_seconds;
        $random = max(0, (int) $post->random_offset_seconds);
        $maximum = $base + $random;

        return "Base: {$base}s\n+ Random: 0–{$random}s\n= Total: {$base}–{$maximum}s";
    }

    public static function colorToInt(string $hex): int
    {
        return (int) hexdec(ltrim($hex, '#'));
    }

    private static function singleLine(mixed $value, int $max): ?string
    {
        $value = trim((string) ($value ?? ''));
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

        if ($value === '') {
            return null;
        }

        return mb_substr($value, 0, $max);
    }

    private static function multiline(mixed $value, int $max): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
