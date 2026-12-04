<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The paragraphs of a saved chapter with their embedding, so a new chapter can be shown the passages it may connect to.
        // Only filled when Similar posts is on. A copy of the chapter text: rebuilt on demand and not exported.
        Schema::create('book_chunks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chapter_id')->constrained('book_chapters')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->text('text');
            $table->jsonb('embedding');
            $table->index('chapter_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('book_chunks');
    }
};
