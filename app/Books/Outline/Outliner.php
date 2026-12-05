<?php

namespace App\Books\Outline;

use App\Ai\AiClient;
use App\Ai\PromptBuilder;
use App\Books\PostIndex;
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

    /** Every post the screen can place, my voice first, then newest. */
    public static function pool(): Collection
    {
        return Content::where('kind', 'post')->orderByDesc('my_voice')->orderByDesc('id')->limit((int) config('books.outline_ui_limit'))->get(['id', 'title', 'master_text']);
    }

    /** @return array<int> posts that are already in a chapter that was made */
    public static function madeIds(Book $book): array
    {
        return BookOutline::where('book_id', $book->id)->whereNotNull('chapter_id')->get()->flatMap->postIds()->all();
    }

    /** @return array{mode: string, total: int, seen: int, indexed: int, placed: int} how much of the archive the AI was shown, for the screen */
    public static function coverage(): array
    {
        return (json_decode((string) Setting::text('outline_coverage'), true) ?: []) + ['mode' => 'none', 'total' => 0, 'seen' => 0, 'indexed' => 0, 'placed' => 0];
    }

    // With Similar posts on, the AI is shown the whole archive as groups (Archive). Without it, only the newest posts, which the screen says.
    public function propose(Book $book): void
    {
        $key = AiKey::usable() ?? throw new RuntimeException('Add an AI key first: Settings, AI keys.');
        $made = self::madeIds($book);
        if (PostIndex::enabled() && PostIndex::vectors(null, 1)) {
            $archive = app(Archive::class);
            $found = $archive->groups($made);
            $view = $archive->render($found);
            $task = 'outline_groups';
            $valid = $view['seen'];
            $groups = $found['groups'];
            $cover = ['mode' => 'archive', 'total' => $found['total'], 'seen' => count($view['seen']), 'indexed' => $found['indexed']];
        } else {
            $pool = self::pool()->reject(fn ($c) => in_array($c->id, $made, true))->take((int) config('books.outline_pool'))->values();
            $pool->isNotEmpty() or throw new RuntimeException('There are no posts to plan a book from yet.');
            $view = ['text' => "<posts>\n".$pool->map(fn ($c) => $c->id.' | '.mb_substr(trim($c->title), 0, 80).' | '.mb_substr((string) preg_replace('/\s+/u', ' ', $c->master_text), 0, 160).' | '.SourceProfile::countWords($c->master_text).' words')->implode("\n")."\n</posts>"];
            $task = 'outline';
            $valid = $pool->pluck('id')->all();
            $groups = [];
            $total = Content::where('kind', 'post')->whereNotIn('id', $made)->count();
            $cover = ['mode' => 'recent', 'total' => $total, 'seen' => count($valid), 'indexed' => 0];
        }
        $model = $key->default_model ?: AiProviders::ALL[$key->provider]['model'];
        $reply = AiClient::for($key->provider, $key->api_key, $model)->complete(app(PromptBuilder::class)->system($task, [], null, null, $book->type), $view['text']);
        $plan = self::parse($reply, $valid, $groups);
        self::store($book, $plan['promise'], $plan['chapters']);
        $cover['placed'] = collect($plan['chapters'])->flatMap(fn ($c) => $c['posts'])->unique()->count();
        Setting::putText('outline_coverage', json_encode($cover));
    }

    /** @param array<int> $valid ids the AI was shown @param array<string, array<int>> $groups group id => its posts, most central first
     *  @return array{promise: string, chapters: array<array{title: string, brief: string, posts: array<int>, treatment: string}>} @throws RuntimeException */
    public static function parse(string $reply, array $valid, array $groups = []): array
    {
        $json = json_decode(trim((string) preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($reply))), true);
        $rows = is_array($json) && is_array($json['chapters'] ?? null) ? $json['chapters'] : [];
        $seen = [];
        $chapters = collect($rows)->filter(fn ($c) => is_array($c) && trim((string) ($c['title'] ?? '')) !== '')->map(function ($c) use ($valid, $groups, &$seen) {
            $ids = collect((array) ($c['groups'] ?? []))->flatMap(fn ($g) => $groups[$g] ?? [])->merge((array) ($c['posts'] ?? []))->map(fn ($i) => (int) $i); // the group's posts, then the loose ones
            $posts = $ids->filter(fn ($i) => in_array($i, $valid, true) && ! isset($seen[$i]))->unique()->take((int) config('books.outline_max_posts'))->values()->all();
            $seen += array_fill_keys($posts, true); // a post goes into one chapter only

            return ['title' => mb_substr(trim($c['title']), 0, 200), 'brief' => mb_substr(trim((string) ($c['brief'] ?? '')), 0, 400), 'posts' => $posts,
                'treatment' => in_array($c['treatment'] ?? '', self::TREATMENTS, true) ? $c['treatment'] : 'develop'];
        })->take((int) config('books.outline_max_chapters'))->values()->all();
        $chapters or throw new RuntimeException('The AI did not return an outline in the expected form. Press Propose again.');

        return ['promise' => mb_substr(trim((string) ($json['promise'] ?? '')), 0, 300), 'chapters' => $chapters];
    }

    /** Replaces the outline, except chapters already made: those stay as they are and only change place. Each chapter may carry the id of a row it keeps. */
    public static function store(Book $book, string $promise, array $chapters): void
    {
        DB::transaction(function () use ($book, $promise, $chapters) {
            $made = BookOutline::where('book_id', $book->id)->whereNotNull('chapter_id')->get()->keyBy('id');
            BookOutline::where('book_id', $book->id)->whereNull('chapter_id')->delete();
            $kept = collect($chapters)->pluck('id')->filter()->all();
            $order = $made->reject(fn ($r) => in_array($r->id, $kept, true))->sortBy('position')->all(); // made chapters the screen did not send stay first
            foreach (array_values($chapters) as $c) {
                $order[] = isset($c['id'], $made[$c['id']]) ? $made[$c['id']] : BookOutline::create(['book_id' => $book->id, 'position' => 0, 'title' => $c['title'], 'brief' => $c['brief'] ?: null,
                    'source_ids' => implode(',', $c['posts']), 'treatment' => $c['treatment']]);
            }
            foreach (array_values($order) as $i => $row) {
                $row->update(['position' => $i + 1]);
            }
            Setting::putText('outline_promise', $promise);
        });
    }
}
