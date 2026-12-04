<?php

namespace App\Books;

use App\Models\Content;
use Illuminate\Support\Collection;

// The posts a chapter is made from: one post, or several joined together ("Use together"). Everything that needs the source text,
// its size or its label goes through here, so one post and many posts follow the same flow.
class SourceSet
{
    public const MAX = 10;
    public const SEPARATOR = "\n\n---\n\n";

    /** @param string|array<int|string>|null $raw "12,15,20" or a list; whatever order it comes in is kept @return array<int> */
    public static function ids(string|array|null $raw): array
    {
        $list = is_array($raw) ? $raw : explode(',', (string) $raw);

        return array_slice(array_values(array_unique(array_filter(array_map('intval', $list), fn ($i) => $i > 0))), 0, self::MAX);
    }

    public static function key(array $ids): string
    {
        return implode(',', $ids);
    }

    /** The posts, in the order given. A post that is gone or is not a post (a chapter) is left out. */
    public static function contents(array $ids): Collection
    {
        $found = Content::where('kind', 'post')->whereIn('id', $ids)->get()->keyBy('id');

        return collect($ids)->map(fn ($id) => $found[$id] ?? null)->filter()->values();
    }

    /** What the AI is given: each post (without hashtags and the like when Book style is on), separated by a line of ---. */
    public static function text(array $ids, bool $strip): string
    {
        return self::contents($ids)->map(fn ($c) => $strip ? SocialCleanup::strip($c->master_text) : $c->master_text)->implode(self::SEPARATOR);
    }

    /** "CNT-12 + CNT-15" */
    public static function label(array $ids): string
    {
        return implode(' + ', array_map(fn ($id) => 'CNT-'.$id, $ids));
    }

    /** The extra instruction for the Plan and Draft prompts when more than one post is joined. */
    public static function rule(array $ids): string
    {
        return count($ids) > 1 ? str_replace('{count}', (string) count($ids), (string) config('books.join_rule')) : '';
    }
}
