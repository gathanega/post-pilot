<?php

namespace App\Services;

/**
 * Single source of truth for the optional Discord embed appearance that is
 * configured per post: title, accent color, image URL, and footer text.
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
            'discord_embed.color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'discord_embed.image_url' => ['nullable', 'string', 'max:'.self::IMAGE_URL_MAX, 'url:https'],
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
            'discord_embed.color' => 'embed color',
            'discord_embed.image_url' => 'embed image URL',
            'discord_embed.footer' => 'embed footer',
        ];
    }

    /**
     * Normalize arbitrary input into a safe, complete embed config.
     * Also acts as defense in depth for callers that bypass validation:
     * oversized values are truncated and unsafe values are dropped.
     *
     * @return array{title: ?string, color: string, image_url: ?string, footer: ?string}
     */
    public static function normalize(mixed $config): array
    {
        $config = is_array($config) ? $config : [];

        $title = self::singleLine($config['title'] ?? null, self::TITLE_MAX);
        $footer = self::singleLine($config['footer'] ?? null, self::FOOTER_MAX);
        $image = trim((string) ($config['image_url'] ?? ''));
        $image = $image !== '' && strlen($image) <= self::IMAGE_URL_MAX
            && preg_match('#^https://\S+$#i', $image) ? $image : null;

        $color = strtoupper(trim((string) ($config['color'] ?? '')));

        if (! preg_match('/^#[0-9A-F]{6}$/', $color)) {
            $color = self::DEFAULT_COLOR;
        }

        return [
            'title' => $title,
            'color' => $color,
            'image_url' => $image,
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
            && $normalized['footer'] === null
            && $normalized['image_url'] === null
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

        $embed = array_filter([
            'title' => $config['title'],
            'description' => trim($content),
            'color' => self::colorToInt($config['color']),
        ], fn ($value) => $value !== null);

        if ($config['image_url'] !== null) {
            $embed['image'] = ['url' => $config['image_url']];
        }

        if ($config['footer'] !== null) {
            $embed['footer'] = ['text' => $config['footer']];
        }

        return [
            'embeds' => [$embed],
            'allowed_mentions' => ['parse' => []],
        ];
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
}
