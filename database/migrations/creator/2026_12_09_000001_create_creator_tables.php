<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Every creator table except the book ones, in its final shape, in one file. It replaces nineteen earlier migrations (deleted,
// 2026-12-09). A schema that already has these tables (a server that ran the old ones) keeps them as they are.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('contents')) {
            return;
        }

        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable(); // plain number, no key to public
            $table->string('event');
            $table->text('detail')->nullable();
            $table->timestamps();
        });

        Schema::create('connected_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('platform');
            $table->string('external_id');
            $table->string('handle');
            $table->string('status')->default('ok'); // ok | reconnect
            $table->boolean('is_source_of_truth')->default(false);
            $table->boolean('import_enabled')->default(true);
            $table->string('import_frequency')->default('hourly');
            $table->timestamp('last_sync_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
            $table->unique(['platform', 'external_id']);
        });

        // Values are encrypted by the model cast and are never exported.
        Schema::create('account_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('connected_account_id')->unique()->constrained('connected_accounts')->cascadeOnDelete();
            $table->text('access_token');
            $table->text('refresh_token')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('refreshed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('account_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_account_id')->constrained('connected_accounts')->cascadeOnDelete();
            $table->foreignId('target_account_id')->constrained('connected_accounts')->cascadeOnDelete();
            $table->string('mode')->default('review'); // review first is the default
            $table->string('what_to_send')->default('text');
            $table->timestamps();
            $table->unique(['source_account_id', 'target_account_id']);
        });

        Schema::create('sync_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('connected_account_id')->constrained('connected_accounts')->cascadeOnDelete();
            $table->string('kind'); // sync | token_refresh
            $table->string('status'); // running | ok | failed
            $table->unsignedInteger('fetched')->default(0);
            $table->unsignedInteger('created')->default(0);
            $table->unsignedInteger('changed')->default(0);
            $table->text('error')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
        });

        // One row per piece of content: this id is the one platform ID.
        Schema::create('contents', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('master_text');
            $table->string('status')->default('imported');
            $table->boolean('source_changed')->default(false);
            $table->string('kind', 10)->default('post'); // post: imported or combined text | article: a chapter made for a book
            $table->boolean('my_voice')->default(false); // the source of the style guide and of the example posts
            $table->softDeletes();
            $table->timestamps();
        });

        // The linked copy on each network (origin, or a target the creator publishes to). No foreign key to connected_accounts:
        // disconnecting an account keeps history. Media is a link only: we never download the file, the address is the network's.
        Schema::create('content_copies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_id')->constrained('contents')->cascadeOnDelete();
            $table->unsignedBigInteger('connected_account_id')->nullable()->index();
            $table->string('platform');
            $table->string('external_id');
            $table->string('permalink')->nullable();
            $table->string('media_type')->nullable();
            $table->text('media_url')->nullable();
            $table->text('thumbnail_url')->nullable();
            $table->timestamp('remote_published_at')->nullable();
            $table->text('source_text');
            $table->string('source_hash', 40);
            $table->string('match_hash', 40)->index();
            $table->boolean('is_origin')->default(false); // only the origin copy can flag source_changed
            $table->string('link_mode')->default('origin'); // origin | auto
            $table->string('status')->default('source'); // source | draft | queued | published | failed
            $table->string('published_hash', 40)->nullable(); // hash of the text last sent, to show when the copy differs
            $table->timestamp('published_at')->nullable();
            $table->text('last_error')->nullable();
            $table->boolean('send_image')->default(true); // the creator's choice, per target copy
            $table->string('image_mode', 10)->nullable(); // how the first send went: caption | separate | null (no picture)
            $table->string('kept_path')->nullable(); // a small kept copy of the picture (optional, step 14); null while only linked
            $table->unsignedInteger('kept_bytes')->default(0);
            $table->timestamps();
            $table->unique(['platform', 'external_id']);
        });

        Schema::create('publish_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_copy_id')->constrained('content_copies')->cascadeOnDelete();
            $table->string('kind'); // publish | republish
            $table->string('status'); // running | sent | failed
            $table->text('error')->nullable();
            $table->timestamps();
        });

        // The pieces a combined content is made of, in order. The text is a snapshot: originals are never changed.
        Schema::create('content_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_id')->constrained('contents')->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->unsignedBigInteger('source_content_id')->nullable();
            $table->string('label');
            $table->text('text');
        });

        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
        });

        Schema::create('content_tag', function (Blueprint $table) {
            $table->foreignId('content_id')->constrained('contents')->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained('tags')->cascadeOnDelete();
            $table->primary(['content_id', 'tag_id']);
        });

        // A row exists only when a target has its own text; no row means "same as master text".
        Schema::create('content_target_texts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_id')->constrained('contents')->cascadeOnDelete();
            $table->string('target'); // youtube | telegram
            $table->text('text');
            $table->timestamps();
            $table->unique(['content_id', 'target']);
        });

        // History. Edits made close together are merged into one entry (see VersionRecorder).
        Schema::create('content_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_id')->constrained('contents')->cascadeOnDelete();
            $table->string('target')->nullable(); // null = master text
            $table->string('note');
            $table->string('title')->nullable();
            $table->text('text');
            $table->timestamps();
            $table->index(['content_id', 'created_at']);
        });

        // The transcript of one video, kept apart from the master text so nothing the creator wrote is touched.
        Schema::create('content_transcripts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('content_id')->index();
            $table->unsignedBigInteger('content_copy_id')->unique();
            $table->string('language', 12)->nullable();
            $table->string('kind', 10); // standard (uploaded captions) | asr (automatic) | stt (speech to text, later)
            $table->text('text');
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->text('value')->nullable();
        });

        // One row per provider. The key is encrypted by the model cast and is never exported (see DATABASE.md).
        Schema::create('ai_keys', function (Blueprint $table) {
            $table->id();
            $table->string('provider')->unique();
            $table->text('api_key');
            $table->string('default_model')->nullable();
            $table->boolean('enabled')->default(true);
            $table->boolean('is_default')->default(false);
            $table->timestamp('last_tested_at')->nullable();
            $table->boolean('last_test_ok')->nullable();
            $table->string('last_test_error')->nullable();
            $table->text('models')->nullable(); // the model names this key can use, as the provider listed them when last tested
            $table->timestamp('models_at')->nullable();
            $table->timestamps();
        });

        // What the AI offered for one tab of one post. Never applied by itself.
        Schema::create('ai_suggestions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('content_id')->index();
            $table->string('target', 20); // master, telegram, youtube
            $table->string('action', 10); // rewrite | shorten
            $table->string('provider', 20);
            $table->string('model', 80);
            $table->string('status', 10)->default('pending'); // pending | offered | applied | dismissed | failed
            $table->text('offered_text')->nullable();
            $table->string('error', 300)->nullable();
            $table->text('instruction')->nullable(); // the creator's instruction used for this suggestion
            $table->boolean('use_style')->default(false);
            $table->string('style_note', 80)->nullable(); // for example "guide + 3 examples", shown in the panel
            $table->timestamps();
        });

        // Saved instructions ("My usual rewrite"). The style guide itself lives in `settings` (style_guide, style_guide_draft).
        Schema::create('ai_instructions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);
            $table->text('text');
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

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

        Schema::create('collections', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->text('cover_url')->nullable(); // a link, never a stored file
            $table->string('visibility')->default('private'); // private | link | public
            $table->softDeletes(); // the Recycle bin, then a purge after 60 days
            $table->timestamps();
        });

        Schema::create('collection_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('collection_id')->constrained('collections')->cascadeOnDelete();
            $table->foreignId('content_id')->constrained('contents')->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->unique(['collection_id', 'content_id']);
        });

        Schema::create('embed_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('collection_id')->unique()->constrained('collections')->cascadeOnDelete();
            $table->string('layout')->default('list'); // list | grid
            $table->string('accent', 7)->default('#0b57d0');
            $table->boolean('show_media')->default(true);
            $table->text('allowed_domains')->nullable(); // one host per line; empty means nobody may frame it
            $table->timestamps();
        });

        // The token is stored encrypted so the embed code can be shown again, and hashed so a request can find it.
        Schema::create('feed_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('collection_id')->constrained('collections')->cascadeOnDelete();
            $table->text('token');
            $table->string('token_hash', 64)->unique();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['feed_tokens', 'embed_settings', 'collection_items', 'collections', 'post_embeddings', 'ai_usage', 'ai_instructions', 'ai_suggestions', 'ai_keys', 'settings',
            'content_transcripts', 'content_versions', 'content_target_texts', 'content_tag', 'tags', 'content_parts', 'publish_jobs', 'content_copies', 'contents',
            'sync_runs', 'account_targets', 'account_tokens', 'connected_accounts', 'activity_log'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
