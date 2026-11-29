<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // "Book style": drop the post's hook, hashtags, emojis and calls to action when a post becomes a chapter.
        Schema::table('book_runs', fn (Blueprint $table) => $table->boolean('strip_social')->default(true));
    }

    public function down(): void
    {
        Schema::table('book_runs', fn (Blueprint $table) => $table->dropColumn('strip_social'));
    }
};
