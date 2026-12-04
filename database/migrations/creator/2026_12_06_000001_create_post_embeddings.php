<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One small number list per post, used only to find similar posts. Plain jsonb so it works on any server; pgvector can
        // replace this column later without touching the code around it. Not exported (it can be rebuilt).
        Schema::create('post_embeddings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_id')->unique()->constrained('contents')->cascadeOnDelete();
            $table->string('model', 60);
            $table->char('text_hash', 40); // the cleaned text it was made from: unchanged text is never sent again
            $table->jsonb('embedding');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_embeddings');
    }
};
