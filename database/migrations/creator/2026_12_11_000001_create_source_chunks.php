<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Long texts (a long post, a video transcript) cut into pieces of about 200 words, each with its embedding, so the whole archive can be
// searched and grouped, not only the first lines of each post. A new table: nothing earlier is changed.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('source_chunks')) {
            return;
        }
        Schema::create('source_chunks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_id')->index()->constrained('contents')->cascadeOnDelete();
            $table->unsignedBigInteger('transcript_id')->nullable(); // empty when the piece is from the post's own text
            $table->unsignedSmallInteger('position');
            $table->text('text');
            $table->char('text_hash', 40); // of the whole source text: unchanged text is never sent again
            $table->jsonb('embedding');
            $table->timestamps();
            $table->index(['content_id', 'transcript_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('source_chunks');
    }
};
