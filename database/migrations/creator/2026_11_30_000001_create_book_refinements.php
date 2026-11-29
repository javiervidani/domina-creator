<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One AI change to a draft: a paragraph, the whole text, or a new paragraph at the end. Applying it keeps the text
        // from before (previous_body) so the last change can be undone.
        Schema::create('book_refinements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('draft_id')->index();
            $table->string('action', 10);                          // expand | shorten | rewrite | example | remove | continue | grammar
            $table->unsignedSmallInteger('paragraph')->nullable(); // 0-based, for the paragraph actions
            $table->string('instruction', 300)->nullable();
            $table->string('status', 8)->default('pending');      // pending | ready | failed | applied | rejected | undone
            $table->longText('replacement')->nullable();
            $table->longText('previous_body')->nullable();
            $table->string('error', 300)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('book_refinements');
    }
};
