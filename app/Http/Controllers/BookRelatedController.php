<?php

namespace App\Http\Controllers;

use App\Ai\AiException;
use App\Ai\Embedder;
use App\Books\PostIndex;
use App\Books\Related;
use App\Books\SourceIndex;
use App\Books\SourceSet;
use App\Jobs\IndexPostsJob;
use App\Models\Setting;
use Illuminate\Http\Request;

// Related posts on the Books page: suggestions for the ticked posts, groups of alike posts, and the opt-in switch with Index now.
class BookRelatedController extends Controller
{
    public function status()
    {
        return response()->json(['key' => Embedder::key() !== null, 'on' => PostIndex::enabled(), 'waiting' => PostIndex::enabled() ? PostIndex::remaining() + SourceIndex::remaining() : 0]);
    }

    public function similar(Request $request, Related $related)
    {
        return response()->json(['posts' => PostIndex::enabled() ? $related->similar(SourceSet::ids($request->query('ids'))) : []]);
    }

    public function groups(Related $related)
    {
        return response()->json(['groups' => PostIndex::enabled() ? $related->groups() : []]);
    }

    public function toggle(Request $request)
    {
        Setting::put('embeddings_enabled', $request->boolean('on'));
        if ($request->boolean('on') && Embedder::key()) {
            $this->queue($request);
        }

        return $request->expectsJson() ? $this->status() : back()->with('status', $request->boolean('on') ? 'Similar posts turned on. Indexing runs in the background.' : 'Similar posts turned off. Nothing more is sent to OpenAI.');
    }

    // One batch now (so the creator sees it work), the rest in the background.
    public function index(Request $request, PostIndex $index)
    {
        if (! PostIndex::enabled()) {
            return response()->json(['error' => 'Turn on similar posts in Settings, AI keys (needs an OpenAI key).'], 422);
        }
        try {
            $index->run(app(Embedder::class)) ?: app(SourceIndex::class)->run(app(Embedder::class));
        } catch (AiException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
        $this->queue($request);

        return $this->status();
    }

    private function queue(Request $request): void
    {
        IndexPostsJob::dispatch($request->attributes->get('creator_id'))->afterResponse();
    }
}
