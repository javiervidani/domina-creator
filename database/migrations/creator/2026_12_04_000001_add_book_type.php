<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The kind of book (teaching guide or personal story). It changes the prompts, the quick prompts and the refine actions.
        Schema::table('books', fn (Blueprint $table) => $table->string('type', 12)->default('teaching'));
    }

    public function down(): void
    {
        Schema::table('books', fn (Blueprint $table) => $table->dropColumn('type'));
    }
};
