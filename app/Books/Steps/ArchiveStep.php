<?php

namespace App\Books\Steps;

use App\Books\Retriever;
use App\Books\SourceSet;
use App\Models\BookRun;
use App\Models\BookRunStep;
use App\Models\Content;

// A platform step, one small embedding call: finds the best passages of the whole archive for this chapter (its title and brief are the
// first line of the request). Nothing is found when Similar posts is off or nothing is close enough, and the chapter is written as before.
class ArchiveStep extends Step
{
    public function run(BookRun $run, BookRunStep $step, Content $source): void
    {
        $own = SourceSet::ids($run->source_ids);
        $rows = app(Retriever::class)->find(strtok((string) $run->prompt, "\n") ?: '', Retriever::excluded($run->book_id, $own));
        $step->update(['output' => Retriever::pack($rows)]);
    }
}
