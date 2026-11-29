<?php

namespace App\Jobs;

use App\Ai\AiClient;
use App\Ai\AiException;
use App\Ai\PromptBuilder;
use App\Ai\StyleContext;
use App\Books\BookStats;
use App\Books\ChatContext;
use App\Books\SourceProfile;
use App\Models\AiKey;
use App\Models\BookDraft;
use App\Models\Content;
use Illuminate\Support\Facades\Log;

// Asks the creator's AI key for one chapter draft. Queued: a slow provider never blocks the page, which polls the draft.
class BookDraftJob extends CreatorJob
{
    public int $tries = 1;

    public int $timeout = 150;

    public function __construct(int $creatorId, public int $draftId)
    {
        parent::__construct($creatorId);
    }

    protected function work(): void
    {
        @set_time_limit(180); // jobs sent with afterResponse() run in the web process, which has its own time limit
        $draft = BookDraft::find($this->draftId);
        if (! $draft || $draft->status !== 'pending') {
            return;
        }
        $source = Content::find($draft->source_content_id);
        $key = AiKey::where('provider', (string) $draft->provider)->first();
        if (! $source || ! $key || ! $key->enabled) {
            $draft->update(['status' => 'failed', 'error' => 'The post or the AI key is no longer available.']);

            return;
        }

        $style = $draft->use_style ? StyleContext::for($source->id) : null;
        $target = BookStats::targetWords(SourceProfile::countWords($source->master_text), $draft->times);

        try {
            $body = AiClient::for($draft->provider, $key->api_key, (string) $draft->model)->converse(
                app(PromptBuilder::class)->system($draft->task, ['target_words' => $target], $style),
                ChatContext::messages($draft, $source));
            $draft->update(['status' => 'ready', 'body' => $body, 'style_note' => $style ? (StyleContext::note($style) ?: null) : null]);
        } catch (AiException $e) {
            Log::warning("Book draft failed (creator {$this->creatorId}, provider {$draft->provider}): ".$e->getMessage()); // no text, no key
            $draft->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 300)]);
        }
    }
}
