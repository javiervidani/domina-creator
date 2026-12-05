<?php

namespace App\Books;

use App\Books\Memory\Context;
use App\Models\BookDraft;
use App\Models\BookRun;
use App\Models\BookRunStep;
use App\Models\Content;

// The conversation sent to the AI for one source post: the post and the first request, then each earlier draft and the
// request that followed it, ending with the current request. Only the last few pairs are sent, so the cost stays flat.
class ChatContext
{
    /** @return array<array{role: string, content: string}> */
    public static function messages(BookDraft $current, Content $source): array
    {
        $earlier = BookDraft::where('book_id', $current->book_id)->where('source_ids', $current->source_ids ?: (string) $source->id)
            ->where('status', 'ready')->where('id', '<', $current->id)->orderByDesc('id')
            ->limit((int) config('books.history_pairs'))->get()->reverse()->values();

        $messages = [];
        foreach ($earlier->concat([$current]) as $i => $draft) {
            $messages[] = ['role' => 'user', 'content' => ($i === 0 ? "Source:\n<source>\n".SourceSet::text(SourceSet::ids($current->source_ids ?: (string) $source->id), self::strip($current))."\n</source>\n\nRequest: " : 'Request: ').$draft->prompt
                .($draft->id === $current->id && ($plan = self::plan($current)) ? "\n\nApproved plan to follow:\n".$plan : '').($draft->id === $current->id ? Context::wrap(Context::forDraft($current)).Retriever::wrap(Retriever::forRun($current)) : '')];
            if ($draft->id !== $current->id) {
                $messages[] = ['role' => 'assistant', 'content' => (string) $draft->body];
            }
        }

        return $messages;
    }

    /** The plan the creator approved for this draft's run, if the run had a plan step. */
    private static function plan(BookDraft $draft): ?string
    {
        $step = $draft->run_id ? BookRunStep::where('run_id', $draft->run_id)->where('key', 'plan')->where('status', 'done')->first() : null;

        return $step && trim((string) $step->output) !== '' ? trim($step->output) : null;
    }

    // Book style (on unless the run says otherwise): the source is shown to the AI without hashtags, emojis and mentions.
    private static function strip(BookDraft $draft): bool
    {
        return (bool) (($draft->run_id ? BookRun::find($draft->run_id)?->strip_social : null) ?? true);
    }
}
