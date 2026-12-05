<?php

namespace App\Http\Controllers;

use App\Books\Outline\Builder;
use App\Books\Outline\Outliner;
use App\Books\PostIndex;
use App\Books\SourceIndex;
use App\Books\SourceProfile;
use App\Jobs\ProposeOutlineJob;
use App\Models\AiKey;
use App\Models\BookChapter;
use App\Models\BookOutline;
use App\Models\Content;
use App\Models\Setting;
use Illuminate\Http\Request;

// The outline screen of the automatic book: propose chapter titles from the posts, edit them, approve. Making the chapters is a later step.
class BookOutlineController extends Controller
{
    public static function setState(string $status, ?string $error = null): void
    {
        Setting::putText('outline_state', json_encode(['status' => $status, 'error' => $error, 'at' => now()->timestamp]));
    }

    public function page()
    {
        return view('books.outline', ['book' => BooksController::book()]);
    }

    public function index()
    {
        $book = BooksController::book();
        $s = json_decode((string) Setting::text('outline_state'), true) ?: ['status' => 'none'];
        if ($s['status'] === 'proposing' && now()->timestamp - ($s['at'] ?? 0) > 600) { // a killed job never reports back
            $s = ['status' => 'failed', 'error' => 'The AI took too long. Try again.'];
        }
        $rows = BookOutline::where('book_id', $book->id)->orderBy('position')->get();
        $pool = Outliner::pool()->keyBy('id');
        $extra = Content::where('kind', 'post')->whereIn('id', $rows->flatMap->postIds()->diff($pool->keys())->all())->get(['id', 'title', 'master_text']); // placed posts older than the pool
        $posts = $pool->concat($extra->keyBy('id'))->map(fn ($c) => ['id' => $c->id, 'cid' => $c->platformId(), 'title' => $c->title, 'words' => SourceProfile::countWords($c->master_text)])->values();

        return response()->json(['status' => $s['status'], 'error' => $s['error'] ?? null, 'ai_ready' => AiKey::usable() !== null, 'type' => $book->type,
            'promise' => (string) Setting::text('outline_promise'), 'posts' => $posts, 'treatments' => Outliner::TREATMENTS,
            'build' => Builder::state(), 'coverage' => Outliner::coverage() + ['waiting' => PostIndex::enabled() ? PostIndex::remaining() + SourceIndex::remaining() : null],
            'chapters' => $rows->map(fn ($r) => ['id' => $r->id, 'title' => $r->title, 'brief' => (string) $r->brief, 'posts' => $r->postIds(), 'treatment' => $r->treatment, 'status' => $r->status, 'error' => $r->error,
                'locked' => (bool) $r->chapter_id, 'edit' => $this->editUrl($r)])->values()]);
    }

    // The outline cannot change under a chapter that is being made.
    private function building()
    {
        return Builder::state()['status'] === 'building' ? response()->json(['error' => 'The book is being made. Press Stop first to change the outline.'], 422) : null;
    }

    private function editUrl(BookOutline $r): ?string
    {
        $content = $r->chapter_id ? Content::find(BookChapter::whereKey($r->chapter_id)->value('content_id')) : null;

        return $content ? route('content.show', $content).'?from=books' : null;
    }

    public function propose(Request $request)
    {
        if ($busy = $this->building()) {
            return $busy;
        }
        if (! AiKey::usable()) {
            return response()->json(['error' => 'Add an AI key first: Settings, AI keys.'], 422);
        }
        self::setState('proposing');
        ProposeOutlineJob::dispatch($request->attributes->get('creator_id'))->afterResponse();

        return response()->json(['queued' => 1]);
    }

    public function save(Request $request)
    {
        if ($busy = $this->building()) {
            return $busy;
        }
        $max = (int) config('books.outline_max_chapters');
        $d = $request->validate(['promise' => ['nullable', 'string', 'max:300'], 'chapters' => ['present', 'array', 'max:'.$max], 'chapters.*.id' => ['nullable', 'integer'], 'chapters.*.title' => ['required', 'string', 'max:200'],
            'chapters.*.brief' => ['nullable', 'string', 'max:400'], 'chapters.*.posts' => ['array', 'max:'.config('books.outline_max_posts')], 'chapters.*.posts.*' => ['integer'],
            'chapters.*.treatment' => ['required', 'in:'.implode(',', Outliner::TREATMENTS)]]);
        $valid = Content::where('kind', 'post')->whereIn('id', collect($d['chapters'])->flatMap(fn ($c) => $c['posts'] ?? [])->all())->pluck('id')->all();
        $seen = array_fill_keys(Outliner::madeIds(BooksController::book()), true); // a post in a chapter that was made cannot be placed again
        $chapters = collect($d['chapters'])->map(function ($c) use ($valid, &$seen) {
            $posts = collect($c['posts'] ?? [])->filter(fn ($i) => in_array($i, $valid, true) && ! isset($seen[$i]))->unique()->values()->all();
            $seen += array_fill_keys($posts, true);

            return ['id' => $c['id'] ?? null, 'title' => trim($c['title']), 'brief' => trim((string) ($c['brief'] ?? '')), 'posts' => $posts, 'treatment' => $c['treatment']];
        })->all();
        Outliner::store(BooksController::book(), trim((string) ($d['promise'] ?? '')), $chapters);
        self::setState('ready'); // an edit after approval asks for the approval again

        return response()->json(['saved' => true]);
    }

    public function approve()
    {
        if (! BookOutline::where('book_id', BooksController::book()->id)->exists()) {
            return response()->json(['error' => 'The outline has no chapters yet.'], 422);
        }
        self::setState('approved');

        return response()->json(['approved' => true]);
    }
}
