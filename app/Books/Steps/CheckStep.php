<?php

namespace App\Books\Steps;

use App\Ai\PromptBuilder;
use App\Books\BookStats;
use App\Books\Memory\Checks;
use App\Books\Memory\Context;
use App\Books\SocialCleanup;
use App\Books\SourceProfile;
use App\Books\SourceSet;
use App\Models\BookDraft;
use App\Models\BookRun;
use App\Models\BookRunStep;
use App\Models\Content;

// The platform (no AI) looks at the draft and reports. It warns and never changes the text.
class CheckStep extends Step
{
    public function run(BookRun $run, BookRunStep $step, Content $source): void
    {
        $draft = BookDraft::where('run_id', $run->id)->where('status', 'ready')->latest('id')->first();
        $body = (string) $draft?->body;
        $clean = preg_replace('~https?://\S+|[#@]\S+~u', ' ', $body);
        // Latin words inside a text that is mostly Hebrew are the usual sign of a model slip.
        $foreign = preg_match_all('/\p{Hebrew}/u', $clean) > 20 ? array_values(array_unique(array_filter(preg_split('/\s+/u', $clean), fn ($w) => preg_match('/^[A-Za-z]{3,}$/', trim($w, '.,;:!?"\'()')) === 1))) : [];

        $memory = Context::available($run->book_id);
        $step->update(['output' => json_encode(['gaps' => count(PromptBuilder::gaps($body)), 'words' => SourceProfile::countWords($body),
            'target' => BookStats::targetWords(SourceProfile::countWords(SourceSet::text(SourceSet::ids($run->source_ids), false)), $run->times), 'foreign' => array_slice($foreign, 0, 5), 'social' => $run->strip_social ? SocialCleanup::leftovers($body) : []] + ($memory ? Checks::of($body, $run->book_id) : []), JSON_UNESCAPED_UNICODE)]);
    }
}
