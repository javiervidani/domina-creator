<?php

namespace App\Books;

use App\Ai\AiClient;
use App\Ai\AiException;
use App\Ai\PromptBuilder;
use App\Ai\StyleContext;
use App\Models\AiKey;
use App\Models\Book;
use App\Models\BookDraft;
use App\Models\BookRefinement;
use App\Models\Content;
use RuntimeException;

// Changes to one draft, one at a time: a paragraph (expand, shorten, rewrite, example, remove), the whole text (grammar) or
// a new paragraph at the end (continue). The AI only proposes; the text changes when the creator applies, and the last
// applied change can be undone.
class Refiner
{
    /** action => [scope, uses the AI] */
    public const ACTIONS = ['expand' => ['paragraph', true], 'shorten' => ['paragraph', true], 'rewrite' => ['paragraph', true], 'example' => ['paragraph', true],
        'remove' => ['paragraph', false], 'continue' => ['end', true], 'grammar' => ['whole', true],
        // Added after a paragraph (shown for the kinds of book that use them, see config/books.php):
        'exercise' => ['after', true], 'takeaway' => ['after', true], 'reflection' => ['after', true], 'scene' => ['after', true]];

    /** @return array<string> the paragraphs of a text, split on blank lines (the page uses the same list) */
    public static function paragraphs(string $body): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\n\s*\n/u', trim($body))), fn ($p) => $p !== ''));
    }

    /** Creates the change. "remove" needs no AI and is applied at once; the others wait for the AI. */
    public function request(BookDraft $draft, string $action, ?int $paragraph, ?string $instruction): BookRefinement
    {
        [$scope, $ai] = self::ACTIONS[$action] ?? throw new RuntimeException('Unknown action.');
        if ($draft->status !== 'ready' || $draft->saved_content_id) {
            throw new RuntimeException('This draft is already saved as a chapter. Edit it in the editor.');
        }
        if (BookRefinement::where('draft_id', $draft->id)->where('status', 'pending')->exists()) {
            throw new RuntimeException('The AI is still working on the last change.');
        }
        if (in_array($scope, ['paragraph', 'after'], true) && ($paragraph === null || ! isset(self::paragraphs((string) $draft->body)[$paragraph]))) {
            throw new RuntimeException('Pick a paragraph.');
        }
        $r = BookRefinement::create(['draft_id' => $draft->id, 'action' => $action, 'paragraph' => in_array($scope, ['paragraph', 'after'], true) ? $paragraph : null,
            'instruction' => $instruction ? mb_substr($instruction, 0, 300) : null, 'status' => $ai ? 'pending' : 'ready']);
        if (! $ai) {
            $this->apply($r->refresh());
        }

        return $r->refresh();
    }

    /** @throws AiException */
    public function generate(BookRefinement $r): void
    {
        $draft = BookDraft::find($r->draft_id);
        $source = $draft ? Content::find($draft->source_content_id) : null;
        $key = $draft ? AiKey::where('provider', (string) $draft->provider)->first() : null;
        if (! $draft || ! $source || ! $key || ! $key->enabled) {
            $r->update(['status' => 'failed', 'error' => 'The draft or the AI key is no longer available.']);

            return;
        }
        $paragraphs = self::paragraphs((string) $draft->body);
        $message = "Chapter so far:\n<chapter>\n".implode("\n\n", $paragraphs)."\n</chapter>"
            .($r->paragraph !== null ? "\n\nParagraph to work on (number ".($r->paragraph + 1).'):'."\n<paragraph>\n".$paragraphs[$r->paragraph]."\n</paragraph>" : '')
            .($r->instruction ? "\n\nThe creator's note for this change: ".$r->instruction : '');
        $style = $draft->use_style ? StyleContext::for($source->id) : null;

        try {
            $text = AiClient::for($draft->provider, $key->api_key, (string) $draft->model)->converse(
                app(PromptBuilder::class)->system('refine_'.$r->action, [], $style, null, Book::typeOf($draft->book_id)), [['role' => 'user', 'content' => $message]]);
            $r->update(['status' => 'ready', 'replacement' => $text]);
        } catch (AiException $e) {
            $r->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 300)]);
        }
    }

    public function apply(BookRefinement $r): void
    {
        $draft = BookDraft::findOrFail($r->draft_id);
        abort_unless($r->status === 'ready' && ! $draft->saved_content_id, 404);
        $p = self::paragraphs((string) $draft->body);

        match ($r->action) {
            'remove' => array_splice($p, (int) $r->paragraph, 1),
            'continue' => $p[] = trim((string) $r->replacement),
            'exercise', 'takeaway', 'reflection', 'scene' => array_splice($p, (int) $r->paragraph + 1, 0, self::paragraphs((string) $r->replacement)),
            'grammar' => $p = self::paragraphs((string) $r->replacement),
            default => array_splice($p, (int) $r->paragraph, 1, self::paragraphs((string) $r->replacement)),
        };
        $r->update(['status' => 'applied', 'previous_body' => $draft->body]);
        $draft->update(['body' => implode("\n\n", $p)]);
    }

    public function discard(BookRefinement $r): void
    {
        if (in_array($r->status, ['ready', 'failed'], true)) {
            $r->update(['status' => 'rejected']);
        }
    }

    /** Puts back the text from before the most recent applied change. */
    public function undo(BookDraft $draft): void
    {
        $last = BookRefinement::where('draft_id', $draft->id)->where('status', 'applied')->latest('id')->first();
        abort_unless($last && ! $draft->saved_content_id, 404);
        $draft->update(['body' => $last->previous_body]);
        $last->update(['status' => 'undone']);
    }
}
