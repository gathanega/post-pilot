<?php

namespace App\Console\Commands;

use App\Services\PostRunner;
use Illuminate\Console\Command;

class DispatchDuePosts extends Command
{
    protected $signature = 'posts:dispatch';

    protected $description = 'Queue deliveries for every scheduled post that is due';

    public function handle(PostRunner $runner): int
    {
        $count = $runner->dispatchDuePosts();

        $this->info("Queued {$count} deliverable(s).");

        return self::SUCCESS;
    }
}
