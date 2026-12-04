<?php

namespace App\Jobs;

use App\Ai\AiException;
use App\Ai\Embedder;
use App\Books\PostIndex;

// Embeds the posts that need it, one batch per run; if more are left it queues itself again. A failure stops quietly:
// the Books page shows how many are still waiting and the creator can press Index now again.
class IndexPostsJob extends CreatorJob
{
    public int $tries = 1;

    protected function work(): void
    {
        if (! PostIndex::enabled()) {
            return;
        }
        try {
            $done = app(PostIndex::class)->run(app(Embedder::class));
        } catch (AiException) {
            return;
        }
        if ($done && PostIndex::remaining() > 0) {
            $this->later(new self($this->creatorId));
        }
    }
}
