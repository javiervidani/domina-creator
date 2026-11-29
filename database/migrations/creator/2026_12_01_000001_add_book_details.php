<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The front and back pages around the chapters: title page (title, subtitle, author), introduction, about the author.
        Schema::table('books', function (Blueprint $table) {
            $table->string('subtitle')->nullable();
            $table->string('author')->nullable();
            $table->text('intro')->nullable();
            $table->text('about')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('books', fn (Blueprint $table) => $table->dropColumn(['subtitle', 'author', 'intro', 'about']));
    }
};
