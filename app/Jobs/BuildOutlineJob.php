<?php

namespace App\Jobs;

use App\Books\Outline\Builder;

// Moves the chapter builder forward for a while: in the web process right after the response, or from a queue worker.
// It stops after a few minutes; the open page and the scheduler start it again, so a long book simply takes several rounds.
class BuildOutlineJob extends CreatorJob
{
    public int $tries = 1;

    public int $timeout = 300;

    protected function work(): void
    {
        @set_time_limit(300);
        $until = microtime(true) + 200;
        for ($i = 0; $i < 12 && microtime(true) < $until && app(Builder::class)->tick(); $i++);
    }
}
