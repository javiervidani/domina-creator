<?php

namespace App\Http\Controllers;

use App\Library\LibraryQuery;
use App\Models\Collection;
use App\Models\ConnectedAccount;
use App\Models\Content;
use Illuminate\Http\Request;

class LibraryController extends Controller
{
    public function __invoke(Request $request)
    {
        $filters = $request->only(['q', 'account', 'status', 'changed', 'view', 'tab']);
        if (($filters['view'] ?? '') === 'articles') { // the old Articles chip is now the Book tab
            $filters = ['tab' => 'book'] + array_diff_key($filters, ['view' => 1]);
        }
        $filters['tab'] = ($filters['tab'] ?? '') === 'book' ? 'book' : 'posts';
        $kinds = Content::selectRaw('kind, count(*) as n')->groupBy('kind')->pluck('n', 'kind');

        return view('library', [
            'items' => LibraryQuery::build($filters)->paginate(25)->withQueryString(),
            'accounts' => ConnectedAccount::orderBy('id')->get(['id', 'platform', 'handle']),
            'collections' => Collection::orderBy('name')->get(['id', 'name']),
            'voiceCount' => Content::where('kind', 'post')->where('my_voice', true)->count(),
            'draftCount' => Content::where('kind', $filters['tab'] === 'book' ? 'article' : 'post')->where('status', 'draft')->count(),
            'postCount' => (int) ($kinds['post'] ?? 0),
            'bookCount' => (int) ($kinds['article'] ?? 0),
            'f' => $filters,
        ]);
    }
}
