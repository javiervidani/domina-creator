<?php

namespace App\Books;

// A flow is a list of steps picked from the source profile. Data, not code, so a new kind of source means a new entry.
// Only the short-post flow exists; a long source is told so instead of being sent to the wrong prompt.
class Flows
{
    public const FLOWS = [
        'short' => ['label' => 'Post to chapter', 'steps' => ['expand'], 'ready' => true],
        'long' => ['label' => 'Lecture to chapters', 'steps' => ['clean', 'outline', 'chapter'], 'ready' => false],
    ];

    public static function for(SourceProfile $profile): array
    {
        return self::FLOWS[$profile->size()] + ['key' => $profile->size()];
    }

    /** The text the chat shows when a source is picked, and the first prompt on offer. */
    public static function opening(SourceProfile $profile): string
    {
        $flow = self::for($profile);

        return $flow['ready']
            ? 'Develop this post into a chapter. Choose the length and press Send, or write your own request.'
            : 'This text is about '.number_format($profile->words).' words, so it is a lecture or podcast. That flow is not built yet; pick a shorter post.';
    }
}
