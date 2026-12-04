<?php

namespace App\Jobs;

use App\Books\Memory\Digester;
use App\Models\BookChapter;

// Makes the book memory of one chapter after it is saved (or when the creator presses Refresh). One try: the result, or the reason, is on the row.
class DigestChapterJob extends CreatorJob
{
    public int $tries = 1;

    public function __construct(int $creatorId, public int $chapterId)
    {
        parent::__construct($creatorId);
    }

    protected function work(): void
    {
        if ($chapter = BookChapter::find($this->chapterId)) {
            app(Digester::class)->run($chapter);
        }
    }
}
