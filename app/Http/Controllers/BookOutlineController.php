<?php

namespace App\Http\Controllers;

use App\Books\Outline\Outliner;
use App\Books\SourceProfile;
use App\Jobs\ProposeOutlineJob;
use App\Models\AiKey;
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
            'chapters' => $rows->map(fn ($r) => ['title' => $r->title, 'brief' => (string) $r->brief, 'posts' => $r->postIds(), 'treatment' => $r->treatment])->values()]);
    }

    public function propose(Request $request)
    {
        if (! AiKey::usable()) {
            return response()->json(['error' => 'Add an AI key first: Settings, AI keys.'], 422);
        }
        self::setState('proposing');
        ProposeOutlineJob::dispatch($request->attributes->get('creator_id'))->afterResponse();

        return response()->json(['queued' => 1]);
    }

    public function save(Request $request)
    {
        $max = (int) config('books.outline_max_chapters');
        $d = $request->validate(['promise' => ['nullable', 'string', 'max:300'], 'chapters' => ['present', 'array', 'max:'.$max], 'chapters.*.title' => ['required', 'string', 'max:200'],
            'chapters.*.brief' => ['nullable', 'string', 'max:400'], 'chapters.*.posts' => ['array', 'max:'.config('books.outline_max_posts')], 'chapters.*.posts.*' => ['integer'],
            'chapters.*.treatment' => ['required', 'in:'.implode(',', Outliner::TREATMENTS)]]);
        $valid = Content::where('kind', 'post')->whereIn('id', collect($d['chapters'])->flatMap(fn ($c) => $c['posts'] ?? [])->all())->pluck('id')->all();
        $seen = [];
        $chapters = collect($d['chapters'])->map(function ($c) use ($valid, &$seen) {
            $posts = collect($c['posts'] ?? [])->filter(fn ($i) => in_array($i, $valid, true) && ! isset($seen[$i]))->unique()->values()->all();
            $seen += array_fill_keys($posts, true);

            return ['title' => trim($c['title']), 'brief' => trim((string) ($c['brief'] ?? '')), 'posts' => $posts, 'treatment' => $c['treatment']];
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
