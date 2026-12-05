<?php

namespace App\Books;

use App\Ai\Embedder;
use App\Models\Content;
use App\Models\ContentTranscript;
use Illuminate\Support\Facades\DB;

// The long texts: a long post's own text and every video transcript, cut into pieces with an embedding each. Together with PostIndex
// (one vector per post) this covers the whole archive. Opt in like PostIndex: texts go to OpenAI only when Similar posts is on.
class SourceIndex
{
    public const BATCH = 40; // pieces per embedding request

    /** A post's own text is cut only when it is longer than this; shorter ones are covered by their one vector. */
    private const LONG_CHARS = 1500;

    /** @return array<string> pieces of about piece_words words, at most piece_max of them */
    public static function pieces(string $text): array
    {
        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice(array_map(fn ($w) => implode(' ', $w), array_chunk($words, (int) config('books.piece_words'))), 0, (int) config('books.piece_max'));
    }

    /** Sources that have no pieces yet, or whose text changed. @return \Generator<array{content: int, transcript: ?int, text: string}> */
    public static function pending(): \Generator
    {
        $have = DB::table('source_chunks')->groupBy('content_id', 'transcript_id', 'text_hash')->get(['content_id', 'transcript_id', 'text_hash'])
            ->mapWithKeys(fn ($r) => [$r->content_id.':'.$r->transcript_id => $r->text_hash])->all();
        foreach (Content::where('kind', 'post')->select('id')->orderByDesc('id')->cursor() as $c) {
            $post = Content::find($c->id);
            $text = SocialCleanup::strip($post->master_text);
            if (mb_strlen($text) > self::LONG_CHARS && ($have[$post->id.':'] ?? null) !== sha1($text)) {
                yield ['content' => $post->id, 'transcript' => null, 'text' => $text];
            }
            foreach (ContentTranscript::where('content_id', $post->id)->get() as $t) {
                if (trim($t->text) !== '' && ($have[$post->id.':'.$t->id] ?? null) !== sha1($t->text)) {
                    yield ['content' => $post->id, 'transcript' => $t->id, 'text' => $t->text];
                }
            }
        }
    }

    public static function remaining(): int
    {
        return iterator_count(self::pending());
    }

    /** Embeds one batch of sources. @return int sources done @throws \App\Ai\AiException */
    public function run(Embedder $embedder): int
    {
        $todo = [];
        $count = 0;
        foreach (self::pending() as $s) {
            $s['pieces'] = self::pieces($s['text']);
            $todo[] = $s;
            $count += count($s['pieces']);
            if ($count >= self::BATCH) {
                break; // the sources found so far fit one request
            }
        }
        $all = array_merge(...array_map(fn ($s) => $s['pieces'], $todo) ?: [[]]);
        $vectors = $all ? $embedder->embed(array_map(fn ($p) => mb_substr($p, 0, 1500), $all)) : [];
        $i = 0;
        foreach ($todo as $s) {
            DB::table('source_chunks')->where('content_id', $s['content'])->where('transcript_id', $s['transcript'])->delete();
            foreach ($s['pieces'] as $n => $piece) {
                DB::table('source_chunks')->insert(['content_id' => $s['content'], 'transcript_id' => $s['transcript'], 'position' => $n, 'text' => $piece, 'text_hash' => sha1($s['text']),
                    'embedding' => json_encode($vectors[$i++]), 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        return count($todo);
    }
}
