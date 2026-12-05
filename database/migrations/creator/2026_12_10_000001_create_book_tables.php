<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// All the book tables, in their final shape, in one file. It replaces the nine earlier book migrations (deleted, 2026-12-10).
// A server that already has the old tables is rebuilt here: the books and their chapters are kept, everything else
// (runs, drafts, refinements, the book's notes) is dropped, as the owner allowed. A new database just creates them.
return new class extends Migration
{
    private const OLD = ['book_chunks', 'book_memory', 'book_sections', 'book_outline', 'book_refinements', 'book_run_steps', 'book_runs', 'book_drafts', 'book_chapters', 'books'];

    public function up(): void
    {
        $keep = ['books' => [], 'book_chapters' => []];
        foreach (array_keys($keep) as $table) {
            $keep[$table] = Schema::hasTable($table) ? DB::table($table)->get()->map(fn ($r) => (array) $r)->all() : [];
        }
        foreach (self::OLD as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('books', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('subtitle')->nullable();
            $table->string('author')->nullable();
            $table->string('language', 5)->default('he');
            $table->string('type', 12)->default('teaching'); // teaching | story (config/books.php)
            $table->text('intro')->nullable();
            $table->text('about')->nullable();
            $table->timestamps();
        });

        // A chapter is a Content (kind article), so the editor, History and AI work on it; this table orders it inside a book.
        Schema::create('book_chapters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('book_id')->index();
            $table->unsignedBigInteger('content_id')->unique();
            $table->unsignedBigInteger('source_content_id')->nullable();
            $table->string('source_ids', 60)->nullable(); // "3,1,2": the posts it was made from, in order
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        // A run of the flow (context, plan, draft, check) in the background, and each of its steps.
        Schema::create('book_runs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('book_id')->index();
            $table->unsignedBigInteger('source_content_id')->index();
            $table->string('source_ids', 60)->nullable();
            $table->string('mode', 6)->default('step');       // step: pause after every step | auto: only after the steps in `pauses`
            $table->string('pauses')->nullable();             // comma separated step keys, auto mode only
            $table->text('prompt');
            $table->unsignedTinyInteger('times')->default(3);
            $table->boolean('use_style')->default(false);
            $table->boolean('strip_social')->default(true);   // Book style: drop hooks, hashtags, emojis and calls to action
            $table->string('status', 8)->default('running');  // running | waiting | done | stopped | failed
            $table->string('error', 300)->nullable();
            $table->timestamp('locked_until')->nullable();    // one runner at a time works on a run
            $table->timestamps();
        });

        Schema::create('book_run_steps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('run_id')->index();
            $table->unsignedTinyInteger('position');
            $table->string('key', 20);                        // context | plan | draft | check
            $table->string('status', 8)->default('pending'); // pending | running | done | skipped | failed
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->longText('output')->nullable();
            $table->string('error', 300)->nullable();
            $table->timestamps();
        });

        // What the AI answered for one request. Nothing becomes a chapter until the creator saves it.
        Schema::create('book_drafts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('book_id')->index();
            $table->unsignedBigInteger('source_content_id')->index();
            $table->string('source_ids', 60)->nullable();
            $table->unsignedBigInteger('run_id')->nullable()->index();
            $table->string('task', 20);                       // expand
            $table->string('status', 10)->default('pending'); // pending | ready | failed
            $table->text('prompt');
            $table->unsignedTinyInteger('times')->default(3);
            $table->boolean('use_style')->default(false);
            $table->text('body')->nullable();
            $table->string('provider', 20)->nullable();
            $table->string('model', 80)->nullable();
            $table->string('style_note', 80)->nullable();
            $table->string('error', 300)->nullable();
            $table->unsignedBigInteger('saved_content_id')->nullable();
            $table->timestamps();
        });

        // One proposed change to a paragraph (or the whole draft); applied or discarded by the creator, the last one can be undone.
        Schema::create('book_refinements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('draft_id')->index();
            $table->string('action', 10);                     // expand | shorten | rewrite | example | remove | continue | grammar | exercise | takeaway | reflection | scene
            $table->unsignedSmallInteger('paragraph')->nullable(); // 0-based
            $table->string('instruction', 300)->nullable();
            $table->string('status', 8)->default('pending'); // pending | ready | failed | applied | rejected | undone
            $table->longText('replacement')->nullable();
            $table->longText('previous_body')->nullable();
            $table->string('error', 300)->nullable();
            $table->timestamps();
        });

        // The book's memory, one row per chapter: what it says (summary), what it introduced (meta.concepts, meta.threads), which posts
        // it came from (meta.posts) and the creator's own notes (meta.comments). The text hash tells when the chapter changed after the
        // notes were made. The embeddings are filled only when Similar posts is on. It can always be rebuilt from the chapters.
        Schema::create('book_memory', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('book_id')->index();
            $table->foreignId('chapter_id')->unique()->constrained('book_chapters')->cascadeOnDelete();
            $table->string('status', 10)->default('pending'); // pending | ready | failed
            $table->string('error', 300)->nullable();
            $table->text('summary')->nullable();
            $table->jsonb('meta')->default('{}');
            $table->char('text_hash', 40)->nullable();
            $table->jsonb('emb_summary')->nullable();
            $table->jsonb('emb_text')->nullable();
            $table->timestamps();
        });

        // The paragraphs of a saved chapter with their embedding, to show a new chapter the passages it may connect to.
        Schema::create('book_chunks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chapter_id')->constrained('book_chapters')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->text('text');
            $table->jsonb('embedding');
            $table->index('chapter_id');
        });

        // NOT USED YET (the automatic book and sections phases). The planned chapters of a book: what the outline proposed and the
        // creator approved, one row per chapter to make, with the posts it is made from and how (keep | restructure | develop).
        Schema::create('book_outline', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('book_id')->index();
            $table->unsignedSmallInteger('position');
            $table->string('title');
            $table->text('brief')->nullable();
            $table->text('source_ids')->nullable();           // any number of posts, so not limited like a run's
            $table->string('treatment', 12)->default('develop');
            $table->string('status', 10)->default('planned'); // planned | running | done | needs_you | failed
            $table->unsignedBigInteger('chapter_id')->nullable();
            $table->string('error', 300)->nullable();
            $table->timestamps();
        });

        // NOT USED YET. A chapter as paragraphs that keep their own id, so one can be edited, moved, referenced and traced to its post.
        // chapter_id is empty for material not placed in a chapter yet.
        Schema::create('book_sections', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('book_id')->index();
            $table->unsignedBigInteger('chapter_id')->nullable()->index();
            $table->unsignedSmallInteger('position')->default(0);
            $table->text('text');
            $table->unsignedBigInteger('source_content_id')->nullable(); // the post it came from
            $table->timestamps();
        });

        foreach ($keep as $table => $rows) {
            foreach ($rows as $row) {
                DB::table($table)->insert($row);
            }
            if ($rows) { // the next new row must not reuse a kept id
                DB::statement("select setval(pg_get_serial_sequence('{$table}', 'id'), (select max(id) from {$table}))");
            }
        }
    }

    public function down(): void
    {
        foreach (self::OLD as $table) {
            Schema::dropIfExists($table);
        }
    }
};
