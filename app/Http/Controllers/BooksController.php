<?php

namespace App\Http\Controllers;

use App\Ai\PromptBuilder;
use App\Ai\StyleContext;
use App\Books\BookStats;
use App\Books\Flows;
use App\Books\SourceProfile;
use App\Books\SourceSet;
use App\Models\AiInstruction;
use App\Models\AiKey;
use App\Models\Book;
use App\Models\BookChapter;
use App\Books\Refiner;
use App\Models\BookDraft;
use App\Models\BookRefinement;
use App\Models\BookRun;
use App\Models\BookRunStep;
use App\Models\Setting;
use App\Models\Content;
use Illuminate\Http\Request;

// The Books page: material on the left, a chat with the AI in the middle, the book (saved chapters) on the right.
// The page loads once; everything on it comes from state(), so the three parts can refresh without a reload.
class BooksController extends Controller
{
    public static function book(): Book
    {
        return Book::first() ?? Book::create(['title' => 'My book']);
    }

    public function index()
    {
        return view('books.index', ['book' => self::book()]);
    }

    public function state(Request $request)
    {
        $book = self::book();
        // No post asked for (a fresh load or a refresh): reopen the one worked on last, so the chat and its drafts are there at once.
        $ids = SourceSet::ids($request->filled('source') ? (string) $request->query('source') : (string) BookRun::where('book_id', $book->id)->latest('id')->value('source_ids'));
        $posts = SourceSet::contents($ids);
        $ids = $posts->pluck('id')->all(); // posts that are gone drop out of the set
        $source = $posts->isEmpty() ? null : $posts;

        return response()->json([
            'book' => ['title' => $book->title, 'subtitle' => $book->subtitle, 'author' => $book->author, 'intro' => $book->intro, 'about' => $book->about, 'type' => $book->type],
            'ai_ready' => (bool) AiKey::usable(),
            'style_available' => StyleContext::available(),
            'quick_prompts' => config('books.types.'.$book->type.'.quick_prompts'),
            'type' => ['key' => $book->type] + config('books.types.'.$book->type),
            'types' => collect(config('books.types'))->map(fn ($t) => ['label' => $t['label'], 'description' => $t['description']]),
            'lengths' => config('books.lengths'),
            'max_sources' => (int) config('books.max_sources'),
            'saved_prompts' => AiInstruction::orderByDesc('is_default')->orderBy('name')->get(['id', 'name', 'text']),
            'materials' => $this->materials((string) $request->query('q', '')),
            'source' => $source ? $this->source($source) : null,
            'runs' => $source ? $this->runs($book, $ids, $source->first()) : [],
            'mode' => Setting::text('books_run_mode') ?: 'step',
            'strip_social' => Setting::text('books_strip_social') !== '0',
            'flow_steps' => collect(Flows::STEPS)->map(fn ($s) => ['label' => $s['label'], 'who' => $s['who']]),
            'chapters' => $this->chapters($book),
            'progress' => BookStats::summary(BookStats::pages($this->chapters($book)->pluck('words'))),
        ]);
    }

    private function materials(string $q)
    {
        $posts = Content::where('kind', 'post')->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('title', 'ilike', '%'.addcslashes($q, '%_\\').'%')->orWhere('master_text', 'ilike', '%'.addcslashes($q, '%_\\').'%')))
            ->orderByDesc('my_voice')->orderByDesc('id')->limit(40)->get(['id', 'title', 'master_text', 'my_voice']);

        return $posts->map(fn ($c) => ['id' => $c->id, 'cid' => $c->platformId(), 'title' => $c->title, 'words' => SourceProfile::countWords($c->master_text), 'my_voice' => $c->my_voice]);
    }

    private function source($posts): array
    {
        $ids = $posts->pluck('id')->all();
        $profile = SourceProfile::of(SourceSet::text($ids, false));

        return ['ids' => $ids, 'cid' => SourceSet::label($ids), 'title' => $posts->first()->title.($posts->count() > 1 ? ' + '.($posts->count() - 1).' more' : ''), 'count' => $posts->count(),
            'words' => $profile->words, 'flow' => Flows::for($profile), 'opening' => Flows::opening($profile, $posts->count())];
    }

    private function runs(Book $book, array $ids, Content $source)
    {
        // A request killed by the server's time limit never reports back: a step stuck for over 10 minutes is retried by the runner (flows:advance).
        return BookRun::where('book_id', $book->id)->where('source_ids', SourceSet::key($ids))->orderBy('id')->get()->map(function ($run) use ($source) {
            $steps = BookRunStep::where('run_id', $run->id)->orderBy('position')->get();
            $draft = BookDraft::where('run_id', $run->id)->where('status', '!=', 'failed')->latest('id')->first();

            return ['id' => $run->id, 'prompt' => $run->prompt, 'times' => $run->times, 'mode' => $run->mode, 'status' => $run->status, 'error' => $run->error,
                'steps' => $steps->map(fn ($s) => ['key' => $s->key, 'label' => Flows::STEPS[$s->key]['label'], 'who' => Flows::STEPS[$s->key]['who'], 'skippable' => Flows::STEPS[$s->key]['skippable'],
                    'status' => $s->status, 'error' => $s->error,
                    'plan' => $s->key === 'plan' ? $s->output : null, 'context' => $s->key === 'context' ? $s->output : null, 'check' => $s->key === 'check' && $s->output ? json_decode($s->output, true) : null]),
                'draft' => $draft ? ['paragraphs' => $draft->body ? Refiner::paragraphs($draft->body) : [], 'refinement' => $this->refinement($draft), 'id' => $draft->id, 'status' => $draft->status, 'body' => $draft->body, 'style_note' => $draft->style_note, 'saved' => (bool) $draft->saved_content_id,
                    'gaps' => $draft->body ? count(PromptBuilder::gaps($draft->body)) : 0, 'words' => $draft->body ? SourceProfile::countWords($draft->body) : 0, 'title' => $source->title] : null];
        });
    }

    // The newest change to a draft that still matters: pending, waiting for apply or discard, failed, or the last applied one (to undo).
    private function refinement(BookDraft $draft): ?array
    {
        // A request killed by the server's time limit never reports back: after 4 minutes a pending change counts as failed.
        BookRefinement::where('draft_id', $draft->id)->where('status', 'pending')->where('created_at', '<', now()->subMinutes(4))->update(['status' => 'failed', 'error' => 'The AI took too long. Try again.']);
        $r = BookRefinement::where('draft_id', $draft->id)->whereIn('status', ['pending', 'ready', 'failed', 'applied'])->latest('id')->first();

        return $r ? ['id' => $r->id, 'action' => $r->action, 'paragraph' => $r->paragraph, 'status' => $r->status, 'replacement' => $r->replacement, 'error' => $r->error,
            'old' => $r->paragraph !== null ? (Refiner::paragraphs((string) ($r->status === 'applied' ? $r->previous_body : $draft->body))[$r->paragraph] ?? null) : null] : null;
    }

    private function chapters(Book $book)
    {
        $chapters = BookChapter::where('book_id', $book->id)->orderBy('position')->get();
        $contents = Content::whereIn('id', $chapters->pluck('content_id'))->get()->keyBy('id');

        return $chapters->map(function ($ch) use ($contents) {
            $c = $contents[$ch->content_id] ?? null;

            return $c ? ['id' => $ch->id, 'title' => $c->title, 'words' => SourceProfile::countWords($c->master_text), 'gaps' => count(PromptBuilder::gaps($c->master_text)),
                'source' => $ch->source_ids ? SourceSet::label(SourceSet::ids($ch->source_ids)) : ($ch->source_content_id ? 'CNT-'.$ch->source_content_id : null), 'edit' => route('content.show', $c).'?from=books'] : null;
        })->filter()->values();
    }
}
