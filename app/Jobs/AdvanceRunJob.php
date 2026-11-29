<?php

namespace App\Jobs;

use App\Books\FlowRunner;
use App\Models\BookRun;

// Moves a run forward, in the web process right after the response (afterResponse) or from a queue worker.
class AdvanceRunJob extends CreatorJob
{
    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(int $creatorId, public int $runId)
    {
        parent::__construct($creatorId);
    }

    protected function work(): void
    {
        @set_time_limit(300); // a step is one AI call; afterResponse jobs run in the web process, which has its own limit
        if ($run = BookRun::find($this->runId)) {
            app(FlowRunner::class)->advanceAll($run);
        }
    }
}
