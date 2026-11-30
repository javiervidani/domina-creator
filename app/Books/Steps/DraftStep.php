<?php

namespace App\Books\Steps;

use App\Ai\AiClient;
use App\Ai\AiException;
use App\Ai\PromptBuilder;
use App\Ai\StyleContext;
use App\Books\BookStats;
use App\Books\ChatContext;
use App\Books\SourceProfile;
use App\Books\SourceSet;
use App\Models\AiKey;
use App\Models\Book;
use App\Models\BookDraft;
use App\Models\BookRun;
use App\Models\BookRunStep;
use App\Models\Content;
use App\Settings\AiProviders;
use RuntimeException;

// The AI writes the chapter draft (following the approved plan when there is one). The draft is its own row, so the chat
// card, editing and Save as chapter work on it; nothing becomes a chapter until the creator saves it.
class DraftStep extends Step
{
    public function run(BookRun $run, BookRunStep $step, Content $source): void
    {
        $key = AiKey::usable() ?? throw new RuntimeException('Add an AI key first: Settings, AI keys.');
        $draft = BookDraft::create(['book_id' => $run->book_id, 'source_content_id' => $source->id, 'source_ids' => $run->source_ids, 'task' => 'expand', 'prompt' => $run->prompt, 'times' => $run->times,
            'use_style' => $run->use_style, 'run_id' => $run->id, 'provider' => $key->provider, 'model' => $key->default_model ?: AiProviders::ALL[$key->provider]['model']]);

        $ids = SourceSet::ids($run->source_ids);
        $style = $run->use_style ? StyleContext::for($ids) : null;
        $target = BookStats::targetWords(SourceProfile::countWords(SourceSet::text($ids, false)), $run->times);
        try {
            $body = AiClient::for($draft->provider, $key->api_key, $draft->model)->converse(
                app(PromptBuilder::class)->system('expand', ['target_words' => $target, 'social_rule' => $run->strip_social ? config('books.social_rule') : '', 'join_rule' => SourceSet::rule($ids)], $style, null, Book::typeOf($run->book_id)), ChatContext::messages($draft, $source));
        } catch (AiException $e) {
            $draft->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 300)]);
            throw $e;
        }
        $draft->update(['status' => 'ready', 'body' => $body, 'style_note' => $style ? (StyleContext::note($style) ?: null) : null]);
        $step->update(['output' => (string) $draft->id]);
    }
}
