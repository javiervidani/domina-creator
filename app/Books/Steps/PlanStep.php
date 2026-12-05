<?php

namespace App\Books\Steps;

use App\Ai\AiClient;
use App\Ai\PromptBuilder;
use App\Books\Memory\Context;
use App\Books\Retriever;
use App\Books\SourceSet;
use App\Models\AiKey;
use App\Models\Book;
use App\Models\BookRun;
use App\Models\BookRunStep;
use App\Models\Content;
use App\Settings\AiProviders;
use RuntimeException;

// The AI proposes a short plan for the chapter. The creator can edit it before the draft step uses it.
class PlanStep extends Step
{
    public function run(BookRun $run, BookRunStep $step, Content $source): void
    {
        $ids = SourceSet::ids($run->source_ids);
        $key = AiKey::usable() ?? throw new RuntimeException('Add an AI key first: Settings, AI keys.');
        $model = $key->default_model ?: AiProviders::ALL[$key->provider]['model'];

        $plan = AiClient::for($key->provider, $key->api_key, $model)->converse(
            app(PromptBuilder::class)->system('plan', ['points' => 5, 'social_rule' => $run->strip_social ? config('books.social_rule') : '', 'join_rule' => SourceSet::rule($ids)], null, null, Book::typeOf($run->book_id)),
            [['role' => 'user', 'content' => "Source:\n<source>\n".SourceSet::text($ids, (bool) $run->strip_social)."\n</source>".Context::wrap(Context::forRun($run)).Retriever::wrap(Retriever::forRun($run))."\n\nRequest: ".$run->prompt]]);

        $step->update(['output' => $plan]);
    }
}
