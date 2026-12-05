<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// One planned chapter of the automatic book: a title, a short brief, the posts it is made from and how to treat them.
class BookOutline extends Model
{
    protected $table = 'book_outline';

    protected $guarded = [];

    /** @return array<int> */
    public function postIds(): array
    {
        return array_values(array_filter(array_map('intval', explode(',', (string) $this->source_ids))));
    }
}
