<?php

namespace App\Books\Steps;

use App\Books\Memory\Context;
use App\Books\SourceSet;
use App\Models\BookRun;
use App\Models\BookRunStep;
use App\Models\Content;

// A platform step, no AI: gathers the "Earlier in the book" notes for this chapter. The creator can edit them before the plan uses them.
class ContextStep extends Step
{
    public function run(BookRun $run, BookRunStep $step, Content $source): void
    {
        $step->update(['output' => app(Context::class)->block($run->book_id, SourceSet::ids($run->source_ids))]);
    }
}
