<?php

namespace App\Jobs;

use App\Books\Refiner;
use App\Models\BookRefinement;

// Asks the AI for one change to a draft, in the web process right after the response. The page polls the change.
class RefineJob extends CreatorJob
{
    public int $tries = 1;

    public function __construct(int $creatorId, public int $refinementId)
    {
        parent::__construct($creatorId);
    }

    protected function work(): void
    {
        @set_time_limit(180);
        $r = BookRefinement::find($this->refinementId);
        if ($r && $r->status === 'pending') {
            app(Refiner::class)->generate($r);
        }
    }
}
