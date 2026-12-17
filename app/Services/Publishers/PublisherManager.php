<?php

namespace App\Services\Publishers;

use App\Models\Connection;
use InvalidArgumentException;

class PublisherManager
{
    public function for(string $platform): Publisher
    {
        return match ($platform) {
            Connection::PLATFORM_DISCORD => app(DiscordPublisher::class),
            Connection::PLATFORM_X => app(XPublisher::class),
            default => throw new InvalidArgumentException("Unsupported platform: {$platform}"),
        };
    }
}
