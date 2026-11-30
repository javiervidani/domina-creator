<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['book_runs', 'book_drafts', 'book_chapters'];

    public function up(): void
    {
        // "Use together": a run, its drafts and the chapter it makes know ALL the posts they came from, in order, as "12,15,20".
        // source_content_id stays as the first of them. Rows made before this are filled in with their single post.
        foreach (self::TABLES as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->string('source_ids', 60)->nullable());
            DB::statement("update {$table} set source_ids = source_content_id::text where source_content_id is not null");
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('source_ids'));
        }
    }
};
