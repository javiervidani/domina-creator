<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Book extends Model
{
    protected $guarded = [];

    /** The kind of book (teaching or story) for a book id; the default if none is set. */
    public static function typeOf(int $id): string
    {
        return (string) (static::whereKey($id)->value('type') ?: config('books.default_type'));
    }
}
