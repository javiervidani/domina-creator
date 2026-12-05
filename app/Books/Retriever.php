<?php

namespace App\Books;

use App\Ai\AiException;
use App\Ai\Embedder;
use App\Books\Outline\Outliner;
use App\Models\Book;
use App\Models\BookDraft;
use App\Models\BookRun;
use App\Models\BookRunStep;
use App\Models\Content;
use App\Models\ContentCopy;
use Illuminate\Support\Facades\DB;

// The best passages of the whole archive for a chapter, found by meaning: pieces of long posts and transcripts, and the short posts
// themselves. Small on purpose (few passages, cut short) because every word is paid for twice, in the plan and in the draft.
class Retriever
{
    /** @param array<int> $exclude posts the chapter already has, or that are in chapters already made @return array<array{id: int, text: string, label: string}> */
    public function find(string $query, array $exclude): array
    {
        if (! PostIndex::enabled() || trim($query) === '') {
            return [];
        }
        try {
            $q = app(Embedder::class)->embed([mb_substr($query, 0, 500)])[0];
        } catch (AiException) {
            return []; // the chapter is simply written without the extra material
        }
        $best = [];
        $pieces = [];
        foreach (DB::table('source_chunks')->select(['id', 'content_id', 'transcript_id', 'text', 'embedding'])->cursor() as $r) {
            $pieces[$r->content_id] = true;
            $this->keep($best, $r->content_id, Vectors::dot($q, json_decode($r->embedding, true)), $r->text, $r->transcript_id ? 'video' : 'post', $exclude);
        }
        foreach (PostIndex::vectors(null, (int) config('books.outline_ui_limit')) as $id => $v) {
            if (! isset($pieces[$id])) { // a long post is covered by its pieces
                $this->keep($best, $id, Vectors::dot($q, $v), null, 'post', $exclude);
            }
        }
        uasort($best, fn ($a, $b) => $b['score'] <=> $a['score']);

        return $this->rows(array_slice(array_filter($best, fn ($b) => $b['score'] >= (float) config('books.rag_threshold')), 0, (int) config('books.rag_top'), true));
    }

    // One passage per post: the closest one.
    private function keep(array &$best, int $id, float $score, ?string $text, string $kind, array $exclude): void
    {
        if (! in_array($id, $exclude, true) && $score > ($best[$id]['score'] ?? -1)) {
            $best[$id] = ['score' => $score, 'text' => $text, 'kind' => $kind];
        }
    }

    private function rows(array $best): array
    {
        $posts = Content::whereIn('id', array_keys($best))->get()->keyBy('id');
        $copies = ContentCopy::whereIn('content_id', array_keys($best))->where('is_origin', true)->get()->keyBy('content_id');

        return collect($best)->filter(fn ($b, $id) => isset($posts[$id]))->map(function ($b, $id) use ($posts, $copies) {
            $c = $copies[$id] ?? null;
            $text = $b['text'] ?? SocialCleanup::strip($posts[$id]->master_text);

            return ['id' => $id, 'text' => mb_substr(trim((string) preg_replace('/\s+/u', ' ', $text)), 0, (int) config('books.rag_chars')),
                'label' => 'CNT-'.$id.' '.trim(($c?->platform ?? '').' '.$b['kind'].' '.($c?->remote_published_at ? $c->remote_published_at->format('Y-m') : ''))];
        })->values()->all();
    }

    /** What the archive step stores: the block for the AI and the post ids it came from. */
    public static function pack(array $rows): string
    {
        return $rows ? json_encode(['ids' => array_column($rows, 'id'), 'text' => implode("\n", array_map(fn ($r) => '['.$r['label'].'] '.$r['text'], $rows))], JSON_UNESCAPED_UNICODE) : '';
    }

    public static function forRun(BookRun|BookDraft $of): array
    {
        $step = BookRunStep::where('run_id', $of instanceof BookRun ? $of->id : $of->run_id)->where('key', 'archive')->where('status', 'done')->first();

        return ($step && $step->output ? json_decode($step->output, true) : null) ?: ['ids' => [], 'text' => ''];
    }

    /** The block as the AI is given it, or nothing. */
    public static function wrap(array $pack): string
    {
        return $pack['text'] ? "\n\n<archive>\nOther passages from the creator's archive, as background only. Never copy their sentences, and use an idea only where it fits this chapter's own source.\n".$pack['text']."\n</archive>" : '';
    }

    public static function excluded(int $bookId, array $own): array
    {
        return array_merge($own, Outliner::madeIds(Book::findOrFail($bookId)));
    }
}
