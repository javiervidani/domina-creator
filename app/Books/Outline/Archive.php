<?php

namespace App\Books\Outline;

use App\Books\PostIndex;
use App\Books\SocialCleanup;
use App\Books\Vectors;
use App\Models\Content;
use App\Models\ContentCopy;
use App\Models\ContentTranscript;
use Illuminate\Support\Facades\DB;

// The whole archive as the AI is shown it: every post in a group of posts about the same thing (from the embeddings, with a post's
// transcript and long-text pieces counted in), a few examples per group, and the posts that belong to no group. Nothing is cut by date.
class Archive
{
    /** @param array<int> $exclude posts already in a chapter that was made @return array{groups: array<string, array<int>>, loose: array<int>, indexed: int, total: int} */
    public function groups(array $exclude): array
    {
        $vectors = array_diff_key(PostIndex::vectors(null, (int) config('books.outline_ui_limit')), array_flip($exclude));
        $pieces = $this->pieceVectors();
        foreach ($vectors as $id => $v) {
            if (isset($pieces[$id])) {
                $vectors[$id] = Vectors::centroid([$v, $pieces[$id]]); // a video is also what is said in it
            }
        }
        $min = (float) config('books.related_threshold');
        $groups = [];
        foreach ($vectors as $id => $v) {
            foreach ($groups as &$g) {
                if (Vectors::dot($vectors[$g[0]], $v) >= $min) {
                    $g[] = $id;

                    continue 2;
                }
            }
            unset($g);
            $groups[] = [$id];
        }
        unset($g); // a leftover reference would be overwritten by the loops below
        usort($groups, fn ($a, $b) => count($b) <=> count($a));
        $named = [];
        $loose = [];
        foreach ($groups as $g) {
            if (count($g) < 2) {
                $loose[] = $g[0];

                continue;
            }
            $c = Vectors::centroid(array_map(fn ($i) => $vectors[$i], $g));
            usort($g, fn ($a, $b) => Vectors::dot($c, $vectors[$b]) <=> Vectors::dot($c, $vectors[$a])); // the most central post first
            $named['G'.(count($named) + 1)] = $g;
        }
        $all = Content::where('kind', 'post')->whereNotIn('id', $exclude)->pluck('id')->all();
        $loose = array_merge($loose, array_values(array_diff($all, array_keys($vectors)))); // posts not indexed yet are shown by title only

        return ['groups' => $named, 'loose' => $loose, 'indexed' => count($vectors), 'total' => count($all)];
    }

    /** The text the AI reads. @return array{text: string, seen: array<int>} seen: the posts it was shown (in a group, or loose) */
    public function render(array $found): array
    {
        $full = (int) config('books.outline_groups_full');
        $short = (int) config('books.outline_groups_short');
        $lines = [];
        $seen = [];
        $n = 0;
        foreach ($found['groups'] as $gid => $ids) {
            $n++;
            $seen = array_merge($seen, $ids);
            $info = $this->info($ids);
            $head = $gid.' | '.count($ids).' posts'.($info['voice'] ? ' | '.$info['voice'].' [my voice]' : '').($info['video'] ? ' | '.$info['video'].' [video]' : '').($info['range'] ? ' | '.$info['range'] : '');
            $examples = array_slice($ids, 0, $n <= $full ? 2 : ($n <= $full + $short ? 1 : 0));
            $lines[] = $head.($examples ? ' | e.g. '.implode(' ; ', array_map(fn ($i) => $this->example($i, $n <= $full ? 160 : 50), $examples)) : '');
        }
        $loose = array_slice($found['loose'], 0, (int) config('books.outline_loose'));
        $titles = Content::whereIn('id', $loose)->pluck('title', 'id');
        $seen = array_merge($seen, $loose);

        return ['text' => "<groups>\n".implode("\n", $lines)."\n</groups>\n<loose>\n".collect($loose)->map(fn ($i) => $i.' | '.mb_substr((string) ($titles[$i] ?? ''), 0, 60))->implode("\n")."\n</loose>", 'seen' => $seen];
    }

    private function example(int $id, int $chars): string
    {
        $c = Content::find($id);
        $text = trim((string) preg_replace('/\s+/u', ' ', SocialCleanup::strip($c->master_text)));
        if (mb_strlen($text) < 80 && ($t = ContentTranscript::where('content_id', $id)->value('text'))) {
            $text = trim((string) preg_replace('/\s+/u', ' ', $t)); // a video whose post text is short: what is said in it
        }

        return $id.' '.mb_substr($c->title, 0, 70).': '.mb_substr($text, 0, $chars);
    }

    /** @return array{voice: int, video: int, range: string} */
    private function info(array $ids): array
    {
        $dates = ContentCopy::whereIn('content_id', $ids)->where('is_origin', true)->whereNotNull('remote_published_at')->pluck('remote_published_at')->sort()->values();

        return ['voice' => Content::whereIn('id', $ids)->where('my_voice', true)->count(), 'video' => ContentTranscript::whereIn('content_id', $ids)->distinct('content_id')->count('content_id'),
            'range' => $dates->isEmpty() ? '' : substr((string) $dates->first(), 0, 7).' to '.substr((string) $dates->last(), 0, 7)];
    }

    /** One vector per post that has pieces (a long text or a transcript): the average of its pieces, summed as the rows stream past. @return array<int, array<float>> */
    private function pieceVectors(): array
    {
        $sum = [];
        $count = [];
        foreach (DB::table('source_chunks')->select(['content_id', 'embedding'])->cursor() as $r) {
            $v = json_decode($r->embedding, true);
            $sum[$r->content_id] = isset($sum[$r->content_id]) ? array_map(fn ($a, $b) => $a + $b, $sum[$r->content_id], $v) : $v;
            $count[$r->content_id] = ($count[$r->content_id] ?? 0) + 1;
        }

        return array_map(fn ($s) => Vectors::centroid([$s]), $sum);
    }
}
