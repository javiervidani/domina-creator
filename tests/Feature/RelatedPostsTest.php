<?php

namespace Tests\Feature;

use App\Ai\Embedder;
use App\Books\PostIndex;
use App\Books\Related;
use App\Models\AiKey;
use App\Models\Content;
use App\Models\Creator;
use App\Models\CreatorMember;
use App\Models\Setting;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CreatorDeletion;
use App\Tenancy\Provisioner;
use App\Tenancy\Tenancy;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// PostgreSQL only. The embedding answer is faked (words hashed into a vector), so there is no key, no cost and no real text.
class RelatedPostsTest extends TestCase
{
    private Creator $creator;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL only.');
        }
        $user = User::create(['name' => 'Rel', 'email' => 'rel'.uniqid().'@example.test', 'password' => 'a-long-password']);
        $this->creator = Creator::create(['name' => 'Rel']);
        CreatorMember::create(['user_id' => $user->id, 'creator_id' => $this->creator->id]);
        app(Provisioner::class)->provision($this->creator->id);
        Http::fake(['api.openai.com/v1/embeddings' => fn (Request $r) => Http::response([
            'data' => collect($r['input'])->map(fn ($t, $i) => ['index' => $i, 'embedding' => $this->vector($t)])->all(), 'usage' => ['prompt_tokens' => 10],
        ])]);
    }

    protected function tearDown(): void
    {
        if (DB::getDriverName() === 'pgsql' && isset($this->creator)) {
            Tenant::where('creator_id', $this->creator->id)->update(['status' => 'pending_deletion', 'purge_at' => now()->subMinute()]);
            app(CreatorDeletion::class)->purgeDue();
        }
        parent::tearDown();
    }

    private function vector(string $text): array
    {
        $v = array_fill(0, 384, 0.0);
        foreach (preg_split('/\W+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) as $w) {
            $v[crc32($w) % 384] += 1;
        }
        $len = sqrt(array_sum(array_map(fn ($x) => $x * $x, $v))) ?: 1;

        return array_map(fn ($x) => $x / $len, $v);
    }

    private function in(callable $f)
    {
        return app(Tenancy::class)->run($this->creator->id, $f);
    }

    private function addPosts(): void
    {
        foreach ([['Sleep', 'sleep rest night bed dream sleep calm'], ['Rest', 'rest sleep night calm bed quiet'], ['Money', 'money price budget cost savings money'], ['Budget', 'budget money savings price cost plan']] as [$t, $b]) {
            Content::create(['title' => $t, 'master_text' => $b]);
        }
        AiKey::create(['provider' => 'openai', 'api_key' => 'sk-fake', 'default_model' => 'm', 'enabled' => true, 'is_default' => true]);
        Setting::put('embeddings_enabled', true);
    }

    public function test_nothing_is_sent_until_the_creator_turns_it_on(): void
    {
        $this->in(function () {
            Content::create(['title' => 'A', 'master_text' => 'text']);
            AiKey::create(['provider' => 'openai', 'api_key' => 'sk-fake', 'default_model' => 'm', 'enabled' => true]);
            $this->assertFalse(PostIndex::enabled());
        });
        Http::assertNothingSent();
    }

    public function test_posts_are_indexed_once_and_again_only_when_the_text_changes(): void
    {
        $this->in(function () {
            $this->addPosts();
            $this->assertSame(4, PostIndex::remaining());
            $this->assertSame(4, app(PostIndex::class)->run(app(Embedder::class)));
            $this->assertSame(0, PostIndex::remaining());
            $this->assertSame(0, app(PostIndex::class)->run(app(Embedder::class)));
            Content::where('title', 'Sleep')->update(['master_text' => 'something else entirely']);
            $this->assertSame(1, PostIndex::remaining());
            $this->assertSame(384, count(json_decode(DB::table('post_embeddings')->value('embedding'))));
        });
        Http::assertSentCount(1);
    }

    public function test_similar_posts_and_groups_keep_each_theme_together(): void
    {
        $this->in(function () {
            $this->addPosts();
            app(PostIndex::class)->run(app(Embedder::class));
            $ids = Content::pluck('id', 'title');
            $similar = collect(app(Related::class)->similar([$ids['Sleep']]))->pluck('id')->all();
            $this->assertSame([$ids['Rest']], $similar);
            $groups = collect(app(Related::class)->groups())->map(fn ($g) => collect($g['posts'])->pluck('id')->sort()->values()->all())->all();
            $this->assertEqualsCanonicalizing([[$ids['Sleep'], $ids['Rest']], [$ids['Money'], $ids['Budget']]], array_map(fn ($g) => $g, $groups));
        });
    }

    public function test_a_failed_call_is_explained_and_changes_nothing(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory); // drop the stub from setUp
        Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'Incorrect API key']], 401)]);
        $this->in(function () {
            $this->addPosts();
            try {
                app(PostIndex::class)->run(app(Embedder::class));
                $this->fail('expected an error');
            } catch (\App\Ai\AiException $e) {
                $this->assertStringContainsString('Incorrect API key', $e->getMessage());
                $this->assertStringNotContainsString('sk-fake', $e->getMessage());
            }
            $this->assertSame(0, DB::table('post_embeddings')->count());
        });
    }
}
