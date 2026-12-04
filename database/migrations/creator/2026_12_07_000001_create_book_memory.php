<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The book's memory, one row per chapter: what it says (summary), what it introduced (meta.concepts, meta.threads), which posts
        // it came from (meta.posts) and the creator's own notes (meta.comments). The text hash tells when the chapter changed after the notes
        // were made. The embeddings are only filled when "Similar posts" is on. Nothing here is the book itself: it can be rebuilt.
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
    }

    public function down(): void
    {
        Schema::dropIfExists('book_memory');
    }
};
