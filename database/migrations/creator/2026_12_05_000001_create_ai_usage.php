<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // How much the creator's own AI key was used, per day, provider and model: calls and tokens (counts only, never any text).
        // "cached" is the part of the input the provider billed at the lower cached price.
        Schema::create('ai_usage', function (Blueprint $table) {
            $table->id();
            $table->date('day');
            $table->string('provider', 20);
            $table->string('model', 80);
            $table->unsignedInteger('calls')->default(0);
            $table->unsignedBigInteger('input_tokens')->default(0);
            $table->unsignedBigInteger('cached_tokens')->default(0);
            $table->unsignedBigInteger('output_tokens')->default(0);
            $table->unique(['day', 'provider', 'model']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage');
    }
};
