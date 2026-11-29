<?php

namespace App\Books;

use App\Models\BookDraft;
use App\Models\BookRunStep;
use App\Models\Content;

// The conversation sent to the AI for one source post: the post and the first request, then each earlier draft and the
// request that followed it, ending with the current request. Only the last few pairs are sent, so the cost stays flat.
class ChatContext
{
    /** @return array<array{role: string, content: string}> */
    public static function messages(BookDraft $current, Content $source): array
    {
        $earlier = BookDraft::where('book_id', $current->book_id)->where('source_content_id', $source->id)
            ->where('status', 'ready')->where('id', '<', $current->id)->orderByDesc('id')
            ->limit((int) config('books.history_pairs'))->get()->reverse()->values();

        $messages = [];
        foreach ($earlier->concat([$current]) as $i => $draft) {
            $messages[] = ['role' => 'user', 'content' => ($i === 0 ? "Source post:\n<source>\n".$source->master_text."\n</source>\n\nRequest: " : 'Request: ').$draft->prompt
                .($draft->id === $current->id && ($plan = self::plan($current)) ? "\n\nApproved plan to follow:\n".$plan : '')];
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
}
