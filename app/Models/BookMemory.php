<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BookMemory extends Model
{
    protected $table = 'book_memory';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['meta' => 'array', 'emb_summary' => 'array', 'emb_text' => 'array'];
    }

    /** What the creator can see and edit in the Book map: summary, concepts, open threads, comments, and the posts it came from. */
    public function notes(): array
    {
        $m = (array) $this->meta;

        return ['summary' => (string) $this->summary, 'concepts' => $m['concepts'] ?? [], 'threads' => $m['threads'] ?? [], 'comments' => $m['comments'] ?? [], 'posts' => $m['posts'] ?? []];
    }
}
