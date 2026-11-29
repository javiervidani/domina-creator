<?php

namespace App\Http\Controllers;

use App\Ai\PromptBuilder;
use App\Books\SourceProfile;
use App\Jobs\BookDraftJob;
use App\Models\AiKey;
use App\Models\BookDraft;
use App\Models\Content;
use App\Settings\AiProviders;
use App\Ai\StyleContext;
use Illuminate\Http\Request;

// One request in the chat: creates the pending draft, queues the job, and lets the page poll for the answer.
class BookChatController extends Controller
{
    public function send(Request $request)
    {
        $data = $request->validate(['source_id' => ['required', 'integer'], 'text' => ['required', 'string', 'max:800'],
            'times' => ['required', 'integer', 'in:'.implode(',', config('books.lengths'))], 'style' => ['nullable', 'boolean']]);

        $source = Content::where('kind', 'post')->find($data['source_id']);
        $key = AiKey::usable();
        if (! $source) {
            return response()->json(['error' => 'Pick a post first.'], 422);
        }
        if (! $key) {
            return response()->json(['error' => 'Add an AI key first: Settings, AI keys.'], 422);
        }
        if (SourceProfile::of($source->master_text)->size() === 'long') {
            return response()->json(['error' => 'This is a long text (a lecture or podcast). That flow is not built yet.'], 422);
        }
        if (BookDraft::where('created_at', '>=', now()->startOfDay())->count() >= (int) config('books.daily_drafts')) {
            return response()->json(['error' => 'Daily limit of '.config('books.daily_drafts').' drafts reached. It protects your key from running up costs.'], 429);
        }

        $draft = BookDraft::create(['book_id' => BooksController::book()->id, 'source_content_id' => $source->id, 'task' => 'expand', 'prompt' => $data['text'],
            'times' => $data['times'], 'use_style' => $request->boolean('style') && StyleContext::available(), 'provider' => $key->provider,
            'model' => $key->default_model ?: AiProviders::ALL[$key->provider]['model']]);
        BookDraftJob::dispatch($request->attributes->get('creator_id'), $draft->id)->afterResponse();

        return response()->json(['draft' => $draft->id]);
    }

    public function status(BookDraft $draft)
    {
        return response()->json(['status' => $draft->status, 'error' => $draft->error,
            'gaps' => $draft->body ? count(PromptBuilder::gaps($draft->body)) : 0]);
    }
}
