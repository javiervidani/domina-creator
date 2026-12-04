<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // post = imported or combined text; article = a chapter the creator developed (docs/steps/18).
        Schema::table('contents', fn (Blueprint $table) => $table->string('kind', 10)->default('post'));

        Schema::create('books', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('language', 5)->default('he');
            $table->timestamps();
        });

        // A chapter is a Content (so the editor, History and AI work on it); this table only orders it inside a book.
        Schema::create('book_chapters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('book_id')->index();
            $table->unsignedBigInteger('content_id')->unique();
            $table->unsignedBigInteger('source_content_id')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        // What the AI answered for one request in the chat. Nothing becomes a chapter until the creator saves it.
        Schema::create('book_drafts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('book_id')->index();
            $table->unsignedBigInteger('source_content_id')->index();
            $table->string('task', 20);                          // expand (more tasks later)
            $table->string('status', 10)->default('pending');   // pending | ready | failed
            $table->text('prompt');                              // what the creator asked
            $table->unsignedTinyInteger('times')->default(3);    // "about N times longer"
            $table->boolean('use_style')->default(false);
            $table->text('body')->nullable();
            $table->string('provider', 20)->nullable();
            $table->string('model', 80)->nullable();
            $table->string('style_note', 80)->nullable();
            $table->string('error', 300)->nullable();
            $table->unsignedBigInteger('saved_content_id')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('book_drafts');
        Schema::dropIfExists('book_chapters');
        Schema::dropIfExists('books');
        Schema::table('contents', fn (Blueprint $table) => $table->dropColumn('kind'));
    }
};
