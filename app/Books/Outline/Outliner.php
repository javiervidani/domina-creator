<?php

namespace App\Books\Outline;

use App\Ai\AiClient;
use App\Ai\PromptBuilder;
use App\Books\SourceProfile;
use App\Models\AiKey;
use App\Models\Book;
use App\Models\BookOutline;
use App\Models\Content;
use App\Models\Setting;
use App\Settings\AiProviders;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

// The outline of the automatic book: one AI call proposes chapter titles from the creator's posts; the creator edits and approves.
// Nothing here writes a chapter. @throws \App\Ai\AiException and RuntimeException with a message the creator can read.
class Outliner
{
    public const TREATMENTS = ['keep', 'develop', 'restructure'];

    /** The posts the AI is shown, and the ones the screen offers to place. */
    public static function pool(): Collection
    {
        return Content::where('kind', 'post')->orderByDesc('my_voice')->orderByDesc('id')->limit((int) config('books.outline_pool'))->get(['id', 'title', 'master_text']);
    }

    public function propose(Book $book): void
    {
        $key = AiKey::usable() ?? throw new RuntimeException('Add an AI key first: Settings, AI keys.');
        $pool = self::pool();
        $pool->isNotEmpty() or throw new RuntimeException('There are no posts to plan a book from yet.');
        $list = $pool->map(fn ($c) => $c->id.' | '.mb_substr(trim($c->title), 0, 80).' | '.mb_substr((string) preg_replace('/\s+/u', ' ', $c->master_text), 0, 160).' | '.SourceProfile::countWords($c->master_text).' words')->implode("\n");
        $model = $key->default_model ?: AiProviders::ALL[$key->provider]['model'];
        $reply = AiClient::for($key->provider, $key->api_key, $model)->complete(app(PromptBuilder::class)->system('outline', [], null, null, $book->type), "<posts>\n".$list."\n</posts>");
        $plan = self::parse($reply, $pool->pluck('id')->all());
        self::store($book, $plan['promise'], $plan['chapters']);
    }

    /** @param array<int> $valid ids the AI was shown @return array{promise: string, chapters: array<array{title: string, brief: string, posts: array<int>, treatment: string}>} @throws RuntimeException */
    public static function parse(string $reply, array $valid): array
    {
        $json = json_decode(trim((string) preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($reply))), true);
        $rows = is_array($json) && is_array($json['chapters'] ?? null) ? $json['chapters'] : [];
        $seen = [];
        $chapters = collect($rows)->filter(fn ($c) => is_array($c) && trim((string) ($c['title'] ?? '')) !== '')->map(function ($c) use ($valid, &$seen) {
            $posts = collect((array) ($c['posts'] ?? []))->map(fn ($i) => (int) $i)->filter(fn ($i) => in_array($i, $valid, true) && ! isset($seen[$i]))->unique()->take((int) config('books.outline_max_posts'))->values()->all();
            $seen += array_fill_keys($posts, true); // a post goes into one chapter only

            return ['title' => mb_substr(trim($c['title']), 0, 200), 'brief' => mb_substr(trim((string) ($c['brief'] ?? '')), 0, 400), 'posts' => $posts,
                'treatment' => in_array($c['treatment'] ?? '', self::TREATMENTS, true) ? $c['treatment'] : 'develop'];
        })->take((int) config('books.outline_max_chapters'))->values()->all();
        $chapters or throw new RuntimeException('The AI did not return an outline in the expected form. Press Propose again.');

        return ['promise' => mb_substr(trim((string) ($json['promise'] ?? '')), 0, 300), 'chapters' => $chapters];
    }

    /** Replaces the whole outline: it is small and edited as one piece. */
    public static function store(Book $book, string $promise, array $chapters): void
    {
        DB::transaction(function () use ($book, $promise, $chapters) {
            BookOutline::where('book_id', $book->id)->delete();
            foreach (array_values($chapters) as $i => $c) {
                BookOutline::create(['book_id' => $book->id, 'position' => $i + 1, 'title' => $c['title'], 'brief' => $c['brief'] ?: null,
                    'source_ids' => implode(',', $c['posts']), 'treatment' => $c['treatment']]);
            }
            Setting::putText('outline_promise', $promise);
        });
    }
}
