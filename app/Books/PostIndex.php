<?php

namespace App\Books;

use App\Ai\Embedder;
use App\Models\Content;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;

// Keeps one embedding per post, so similar posts can be found. Opt in: texts go to OpenAI only when the creator turned it on.
class PostIndex
{
    public const BATCH = 40;

    public static function enabled(): bool
    {
        return Setting::flag('embeddings_enabled') && Embedder::key() !== null;
    }

    /** What is embedded: the title and the post without hashtags and emojis, cut short (a long text adds cost, not accuracy). */
    public static function text(Content $c): string
    {
        return mb_substr($c->title."\n".SocialCleanup::strip($c->master_text), 0, 2000);
    }

    /** Posts that have no embedding yet, or whose text changed since. @return \Illuminate\Support\Collection<int, Content> */
    public static function pending(int $limit = self::BATCH)
    {
        $have = DB::table('post_embeddings')->pluck('text_hash', 'content_id');

        return Content::where('kind', 'post')->orderByDesc('id')->get()
            ->filter(fn ($c) => ($have[$c->id] ?? null) !== sha1(self::text($c)))->take($limit)->values();
    }

    public static function remaining(): int
    {
        return self::pending(100000)->count();
    }

    /** Embeds one batch. @return int how many were done @throws \App\Ai\AiException */
    public function run(Embedder $embedder): int
    {
        $posts = self::pending();
        if ($posts->isEmpty()) {
            return 0;
        }
        $texts = $posts->map(fn ($c) => self::text($c))->all();
        $vectors = $embedder->embed($texts);
        foreach ($posts as $i => $c) {
            DB::table('post_embeddings')->upsert([[
                'content_id' => $c->id, 'model' => config('books.embedding_model'), 'text_hash' => sha1($texts[$i]),
                'embedding' => json_encode($vectors[$i]), 'created_at' => now(), 'updated_at' => now(),
            ]], ['content_id'], ['model', 'text_hash', 'embedding', 'updated_at']);
        }

        return $posts->count();
    }

    /** @return array<int, array<float>> post id => vector, for the posts that have one */
    public static function vectors(?array $ids = null, ?int $limit = null): array
    {
        $q = DB::table('post_embeddings')->join('contents', 'contents.id', '=', 'post_embeddings.content_id')->whereNull('contents.deleted_at')->where('contents.kind', 'post');
        $rows = $ids === null ? $q->orderByDesc('contents.id')->limit($limit ?? (int) config('books.related_pool'))->get(['content_id', 'embedding']) : $q->whereIn('content_id', $ids)->get(['content_id', 'embedding']);

        return $rows->mapWithKeys(fn ($r) => [$r->content_id => json_decode($r->embedding, true)])->all();
    }
}
