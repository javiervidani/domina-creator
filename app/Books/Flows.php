<?php

namespace App\Books;

use App\Books\Steps\ArchiveStep;
use App\Books\Steps\CheckStep;
use App\Books\Steps\ContextStep;
use App\Books\Steps\DraftStep;
use App\Books\Steps\PlanStep;
use App\Books\Steps\Step;

// A flow is a list of steps picked from the source profile. Data, not code, so a new kind of source means a new entry.
// Only the short-post flow exists; a long source is told so instead of being sent to the wrong prompt.
class Flows
{
    public const FLOWS = [
        'short' => ['label' => 'Post to chapter', 'steps' => ['plan', 'draft', 'check'], 'ready' => true],
        'long' => ['label' => 'Lecture to chapters', 'steps' => ['clean', 'outline', 'chapter'], 'ready' => false],
    ];

    // Every step a flow can use: its label, who does it, and the class that runs it. Add a step here and in a flow above.
    public const STEPS = [
        'archive' => ['label' => 'Archive', 'who' => 'platform', 'class' => ArchiveStep::class, 'skippable' => false],
        'context' => ['label' => 'Context', 'who' => 'platform', 'class' => ContextStep::class, 'skippable' => false],
        'plan' => ['label' => 'Plan', 'who' => 'ai', 'class' => PlanStep::class, 'skippable' => true],
        'draft' => ['label' => 'Draft', 'who' => 'ai', 'class' => DraftStep::class, 'skippable' => false],
        'check' => ['label' => 'Check', 'who' => 'platform', 'class' => CheckStep::class, 'skippable' => false],
    ];

    /** A request that follows an earlier draft revises it, so the plan and context steps are left out; context is also left out when the book has no memory yet. @return array<string> */
    public static function stepKeys(SourceProfile $profile, bool $revise, bool $memory = false, bool $archive = false): array
    {
        $steps = self::for($profile)['steps'];
        if ($memory && ! $revise && $profile->size() === 'short') {
            array_unshift($steps, 'context');
        }

        if ($archive && ! $revise && $profile->size() === 'short') {
            array_unshift($steps, 'archive'); // only for chapters made from the outline
        }

        return array_values(array_filter($steps, fn ($k) => ! ($revise && $k === 'plan')));
    }

    public static function handler(string $key): Step
    {
        return app(self::STEPS[$key]['class']);
    }

    public static function for(SourceProfile $profile): array
    {
        return self::FLOWS[$profile->size()] + ['key' => $profile->size()];
    }

    /** The text the chat shows when a source is picked, and the first prompt on offer. */
    public static function opening(SourceProfile $profile, int $posts = 1): string
    {
        $flow = self::for($profile);

        return $flow['ready']
            ? ($posts > 1 ? 'Join these '.$posts.' posts into one chapter. Choose the length and press Send: the plan shows how they fit together.' : 'Develop this post into a chapter. Choose the length and press Send, or write your own request.')
            : 'This text is about '.number_format($profile->words).' words, so it is a lecture or podcast. That flow is not built yet; pick a shorter post.';
    }
}
