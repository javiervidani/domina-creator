<?php

namespace App\Books;

use App\Models\Content;

// "Which posts go together?" Answered from the stored embeddings, with no AI call at the moment of asking.
class Related
{
    /** Posts like the given ones (their average), best first. @param array<int> $ids @return array<array{id:int,title:string,score:int}> */
    public function similar(array $ids, int $limit = 6): array
    {
        $have = PostIndex::vectors($ids);
        if (! $have) {
            return [];
        }
        $pool = array_diff_key(PostIndex::vectors(), array_flip($ids));
        $hits = Vectors::nearest(Vectors::centroid(array_values($have)), $pool, $limit, (float) config('books.related_threshold'));

        return $this->rows($hits);
    }

    /** Groups of alike posts: each post joins the first group whose first post it resembles, so groups stay on one theme.
     *  @return array<array{posts: array<array{id:int,title:string,score:int}>}> biggest first, groups of two or more only */
    public function groups(int $max = 8): array
    {
        $pool = PostIndex::vectors();
        $min = (float) config('books.related_threshold');
        $groups = [];
        foreach ($pool as $id => $v) {
            foreach ($groups as &$g) {
                if (count($g) < SourceSet::MAX && Vectors::dot($pool[$g[0]], $v) >= $min) {
                    $g[] = $id;
                    continue 2;
                }
            }
            unset($g);
            $groups[] = [$id];
        }
        unset($g);
        $groups = array_filter($groups, fn ($g) => count($g) > 1);
        usort($groups, fn ($a, $b) => count($b) <=> count($a));

        return array_map(fn ($g) => ['posts' => $this->rows(array_map(fn ($id) => Vectors::dot($pool[$g[0]], $pool[$id]), array_combine($g, $g)))], array_slice($groups, 0, $max));
    }

    /** @param array<int, float> $scores id => similarity */
    private function rows(array $scores): array
    {
        $titles = Content::whereIn('id', array_keys($scores))->pluck('title', 'id');

        return collect($scores)->map(fn ($s, $id) => ['id' => $id, 'title' => (string) ($titles[$id] ?? ''), 'score' => (int) round(min($s, 1) * 100)])->values()->all();
    }
}
