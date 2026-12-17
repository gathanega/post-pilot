<?php

namespace App\Services\Publishers;

use App\Models\Connection;
use App\Services\PublishResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class XPublisher implements Publisher
{
    public const MAX_LENGTH = 280;

    public const ENDPOINT = 'https://api.x.com/2/tweets';

    public function maxLength(): int
    {
        return self::MAX_LENGTH;
    }

    public function publish(Connection $connection, string $content, mixed $options = []): PublishResult
    {
        $token = trim((string) ($connection->credentials['access_token'] ?? ''));

        if ($token === '') {
            return PublishResult::failure('X access token is missing.');
        }

        $content = trim($content);

        if ($content === '') {
            return PublishResult::failure('Post content is empty.');
        }

        if (mb_strlen($content) > self::MAX_LENGTH) {
            return PublishResult::failure('Content is too long for X (max '.self::MAX_LENGTH.' characters).');
        }

        try {
            $response = Http::asJson()
                ->acceptJson()
                ->withToken($token)
                ->timeout(15)
                ->post(self::ENDPOINT, ['text' => $content]);
        } catch (ConnectionException $e) {
            return PublishResult::failure('Could not reach X: '.$e->getMessage());
        } catch (Throwable $e) {
            return PublishResult::failure('X request failed: '.$e->getMessage());
        }

        if ($response->successful()) {
            return PublishResult::success($response->status(), $response->body());
        }

        $detail = $response->json('detail')
            ?? $response->json('title')
            ?? Str::limit($response->body(), 300);

        return PublishResult::failure(
            'X returned HTTP '.$response->status().': '.$detail,
            $response->status(),
            $response->body(),
        );
    }
}
