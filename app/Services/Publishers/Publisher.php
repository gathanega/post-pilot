<?php

namespace App\Services\Publishers;

use App\Models\Connection;
use App\Services\PublishResult;

interface Publisher
{
    /**
     * Publish the given content through the connection.
     */
    public function publish(Connection $connection, string $content, mixed $options = []): PublishResult;

    /**
     * Maximum content length accepted by the platform.
     */
    public function maxLength(): int;
}
