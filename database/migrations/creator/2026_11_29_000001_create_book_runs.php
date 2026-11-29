<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One pass of a flow over one source post. The runner moves it forward step by step, in the background.
        Schema::create('book_runs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('book_id')->index();
            $table->unsignedBigInteger('source_content_id')->index();
            $table->string('mode', 6)->default('step');          // step: pause after every step | auto: only after the steps in `pauses`
            $table->string('pauses')->nullable();                 // comma separated step keys, auto mode only
            $table->text('prompt');                               // what the creator asked
            $table->unsignedTinyInteger('times')->default(3);
            $table->boolean('use_style')->default(false);
            $table->string('status', 8)->default('running');     // running | waiting | done | stopped | failed
            $table->string('error', 300)->nullable();
            $table->timestamp('locked_until')->nullable();        // one runner at a time works on a run
            $table->timestamps();
        });

        Schema::create('book_run_steps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('run_id')->index();
            $table->unsignedTinyInteger('position');
            $table->string('key', 20);                            // plan | draft | check
            $table->string('status', 8)->default('pending');     // pending | running | done | skipped | failed
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->longText('output')->nullable();
            $table->string('error', 300)->nullable();
            $table->timestamps();
        });

        Schema::table('book_drafts', fn (Blueprint $table) => $table->unsignedBigInteger('run_id')->nullable()->index());
    }

    public function down(): void
    {
        Schema::table('book_drafts', fn (Blueprint $table) => $table->dropColumn('run_id'));
        Schema::dropIfExists('book_run_steps');
        Schema::dropIfExists('book_runs');
    }
};
