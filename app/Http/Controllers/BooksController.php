<?php

namespace App\Http\Controllers;

use App\Ai\PromptBuilder;
use App\Ai\StyleContext;
use App\Books\BookStats;
use App\Books\Flows;
use App\Books\SourceProfile;
use App\Models\AiInstruction;
use App\Models\AiKey;
use App\Models\Book;
use App\Models\BookChapter;
use App\Models\BookDraft;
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
        // A request killed by the server's time limit never reports back: after 4 minutes a pending draft counts as failed.
        BookDraft::where('status', 'pending')->where('created_at', '<', now()->subMinutes(4))->update(['status' => 'failed', 'error' => 'The AI took too long. Try again.']);
        $source = $request->filled('source') ? Content::where('kind', 'post')->find((int) $request->query('source')) : null;

        return response()->json([
            'book' => ['title' => $book->title],
            'ai_ready' => (bool) AiKey::usable(),
            'style_available' => StyleContext::available(),
            'quick_prompts' => config('books.quick_prompts'),
            'lengths' => config('books.lengths'),
            'saved_prompts' => AiInstruction::orderByDesc('is_default')->orderBy('name')->get(['id', 'name', 'text']),
            'materials' => $this->materials((string) $request->query('q', '')),
            'source' => $source ? $this->source($source) : null,
            'messages' => $source ? $this->messages($book, $source) : [],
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

    private function source(Content $c): array
    {
        $profile = SourceProfile::of($c->master_text);

        return ['id' => $c->id, 'cid' => $c->platformId(), 'title' => $c->title, 'words' => $profile->words, 'flow' => Flows::for($profile), 'opening' => Flows::opening($profile)];
    }

    private function messages(Book $book, Content $source)
    {
        return BookDraft::where('book_id', $book->id)->where('source_content_id', $source->id)->orderBy('id')->get()->map(fn ($d) => [
            'id' => $d->id, 'prompt' => $d->prompt, 'status' => $d->status, 'body' => $d->body, 'error' => $d->error, 'times' => $d->times,
            'style_note' => $d->style_note, 'gaps' => $d->body ? count(PromptBuilder::gaps($d->body)) : 0, 'saved' => (bool) $d->saved_content_id,
            'title' => $source->title, 'words' => $d->body ? SourceProfile::countWords($d->body) : 0]);
    }

    private function chapters(Book $book)
    {
        $chapters = BookChapter::where('book_id', $book->id)->orderBy('position')->get();
        $contents = Content::whereIn('id', $chapters->pluck('content_id'))->get()->keyBy('id');

        return $chapters->map(function ($ch) use ($contents) {
            $c = $contents[$ch->content_id] ?? null;

            return $c ? ['id' => $ch->id, 'title' => $c->title, 'words' => SourceProfile::countWords($c->master_text), 'gaps' => count(PromptBuilder::gaps($c->master_text)),
                'source' => $ch->source_content_id ? 'CNT-'.$ch->source_content_id : null, 'edit' => route('content.show', $c)] : null;
        })->filter()->values();
    }
}
