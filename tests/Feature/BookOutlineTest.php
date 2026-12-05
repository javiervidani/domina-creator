<?php

namespace Tests\Feature;

use App\Ai\Embedder;
use App\Books\Outline\Archive;
use App\Books\Outline\Builder;
use App\Books\Outline\Outliner;
use App\Books\SourceIndex;
use App\Models\AiKey;
use App\Models\Book;
use App\Models\BookChapter;
use App\Models\BookOutline;
use App\Models\Content;
use App\Models\ContentTranscript;
use App\Models\Creator;
use App\Models\CreatorMember;
use App\Models\Setting;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CreatorDeletion;
use App\Tenancy\Provisioner;
use App\Tenancy\Tenancy;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

// PostgreSQL only. Fake AI answers only. Makes its own creator and removes it.
class BookOutlineTest extends TestCase
{
    private Creator $creator;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL only.');
        }
        $user = User::create(['name' => 'Out', 'email' => 'out'.uniqid().'@example.test', 'password' => 'a-long-password']);
        $this->creator = Creator::create(['name' => 'Out']);
        CreatorMember::create(['user_id' => $user->id, 'creator_id' => $this->creator->id]);
        app(Provisioner::class)->provision($this->creator->id);
        $this->in(function () {
            Book::create(['title' => 'Test']);
            AiKey::create(['provider' => 'openai', 'api_key' => 'sk-fake', 'default_model' => 'm', 'enabled' => true, 'is_default' => true]);
            foreach (['Sleep', 'Money', 'Focus'] as $t) {
                Content::create(['title' => $t, 'master_text' => 'A post about '.$t.'.']);
            }
        });
        $this->actingAs($user);
    }

    protected function tearDown(): void
    {
        if (DB::getDriverName() === 'pgsql' && isset($this->creator)) {
            Tenant::where('creator_id', $this->creator->id)->update(['status' => 'pending_deletion', 'purge_at' => now()->subMinute()]);
            app(CreatorDeletion::class)->purgeDue();
        }
        parent::tearDown();
    }

    private function in(callable $f)
    {
        return app(Tenancy::class)->run($this->creator->id, $f);
    }

    public function test_the_answer_keeps_only_known_posts_once_and_fixes_the_treatment(): void
    {
        $plan = Outliner::parse("```json\n".json_encode(['promise' => 'Rest', 'chapters' => [
            ['title' => 'One', 'brief' => 'b', 'posts' => [1, 2, 99], 'treatment' => 'keep'],
            ['title' => 'Two', 'posts' => [2, 3], 'treatment' => 'nonsense'],
            ['title' => '', 'posts' => [3]],
            ['title' => 'Closing', 'posts' => []],
        ]])."\n```", [1, 2, 3]);
        $this->assertSame([[1, 2], [3], []], array_column($plan['chapters'], 'posts'));
        $this->assertSame(['keep', 'develop', 'develop'], array_column($plan['chapters'], 'treatment'));
        $this->expectException(RuntimeException::class);
        Outliner::parse('I would start with sleep.', [1]);
    }

    public function test_propose_stores_the_outline_and_a_second_proposal_replaces_it(): void
    {
        $reply = json_encode(['promise' => 'Rest well', 'chapters' => [['title' => 'Sleep', 'brief' => 'why', 'posts' => [1], 'treatment' => 'develop'], ['title' => 'Close', 'brief' => '', 'posts' => []]]]);
        Http::fake(['api.openai.com/*' => Http::response(['choices' => [['message' => ['content' => $reply]]]])]);
        $this->in(function () {
            app(Outliner::class)->propose(Book::first());
            app(Outliner::class)->propose(Book::first());
            $this->assertSame(2, BookOutline::count());
            $this->assertSame([1], BookOutline::orderBy('position')->first()->postIds());
            $this->assertSame('Rest well', Setting::text('outline_promise'));
        });
        Http::assertSent(fn ($r) => str_contains(json_encode($r->data()), 'Money')); // the posts were sent
    }

    public function test_the_screen_saves_edits_places_a_post_once_and_approval_needs_chapters(): void
    {
        $this->postJson(route('books.outline.approve'))->assertStatus(422);
        $this->putJson(route('books.outline.save'), ['promise' => 'P', 'chapters' => [
            ['title' => 'A', 'brief' => '', 'posts' => [1, 2], 'treatment' => 'keep'],
            ['title' => 'B', 'posts' => [2, 3, 777], 'treatment' => 'restructure'],
        ]])->assertOk();
        $data = $this->getJson(route('books.outline.data'))->assertOk()->json();
        $this->assertSame([[1, 2], [3]], array_column($data['chapters'], 'posts'));
        $this->assertSame('ready', $data['status']);
        $this->assertCount(3, $data['posts']);
        $this->postJson(route('books.outline.approve'))->assertOk();
        $this->assertSame('approved', $this->getJson(route('books.outline.data'))->json('status'));
        $this->putJson(route('books.outline.save'), ['chapters' => [['title' => 'A', 'posts' => [1], 'treatment' => 'keep']]])->assertOk();
        $this->assertSame('ready', $this->getJson(route('books.outline.data'))->json('status')); // an edit asks for approval again
        $this->putJson(route('books.outline.save'), ['chapters' => [['title' => 'A', 'posts' => [], 'treatment' => 'bad']]])->assertStatus(422);
        $this->get(route('books.outline'))->assertOk();
    }

    private function fakeAi(): void
    {
        Http::swap(new Factory);
        Http::fake(['api.openai.com/*' => Http::response(['choices' => [['message' => ['content' => 'A chapter text with [[your own story]] in it.']]]])]);
    }

    private function runBuild(): void
    {
        for ($i = 0; $i < 40 && app(Builder::class)->tick(); $i++);
    }

    public function test_the_builder_makes_only_the_asked_number_of_chapters_in_order_and_flags_gaps(): void
    {
        $this->fakeAi();
        $this->in(function () {
            Outliner::store(Book::first(), 'P', [['title' => 'First', 'brief' => 'a', 'posts' => [1], 'treatment' => 'develop'], ['title' => 'Empty', 'brief' => '', 'posts' => [], 'treatment' => 'develop'],
                ['title' => 'Second', 'brief' => 'b', 'posts' => [2], 'treatment' => 'keep'], ['title' => 'Third', 'brief' => 'c', 'posts' => [3], 'treatment' => 'develop']]);
            app(Builder::class)->start(2);
            $this->runBuild();
            $rows = BookOutline::orderBy('position')->get();
            $this->assertSame(['needs_you', 'needs_you', 'needs_you', 'planned'], $rows->pluck('status')->all()); // the gap in the text needs the creator
            $this->assertNull($rows[1]->chapter_id); // no posts: nothing made, and it did not use up a chapter
            $this->assertSame(['First', 'Second'], BookChapter::orderBy('position')->get()->map(fn ($c) => Content::find($c->content_id)->title)->all());
            $this->assertStringContainsString('gap', $rows[0]->error);
            $this->assertSame('finished', Builder::state()['status']);
            $this->assertStringContainsString('Chapter title: First', Http::recorded()->map(fn ($r) => json_encode($r[0]->data()))->implode(' '));
        });
    }

    public function test_stopping_puts_the_chapter_back_and_made_chapters_survive_a_new_outline(): void
    {
        $this->fakeAi();
        $this->in(function () {
            Outliner::store(Book::first(), 'P', [['title' => 'First', 'brief' => '', 'posts' => [1], 'treatment' => 'develop'], ['title' => 'Second', 'brief' => '', 'posts' => [2], 'treatment' => 'develop']]);
            app(Builder::class)->start(1);
            $this->runBuild();
            $made = BookOutline::where('title', 'First')->first();
            $this->assertNotNull($made->chapter_id);
            Outliner::store(Book::first(), 'P2', [['id' => $made->id, 'title' => 'Changed', 'brief' => '', 'posts' => [3], 'treatment' => 'keep'], ['title' => 'New', 'brief' => '', 'posts' => [2], 'treatment' => 'keep']]);
            $this->assertSame('First', $made->fresh()->title); // a made chapter is not edited from the outline
            $this->assertSame(['First', 'New'], BookOutline::orderBy('position')->pluck('title')->all());
            app(Builder::class)->start(1);
            app(Builder::class)->tick();
            $this->assertSame('running', BookOutline::where('title', 'New')->value('status'));
            app(Builder::class)->stop();
            $this->assertSame('planned', BookOutline::where('title', 'New')->value('status'));
            $this->assertSame('stopped', Builder::state()['status']);
        });
    }

    public function test_the_outline_cannot_change_while_the_book_is_being_made(): void
    {
        $this->in(fn () => Builder::put('building', 2));
        $this->putJson(route('books.outline.save'), ['chapters' => []])->assertStatus(422);
        $this->postJson(route('books.build.start'), ['count' => 2])->assertStatus(422);
        $this->in(fn () => Builder::put('idle'));
        $this->postJson(route('books.build.start'), ['count' => 2])->assertStatus(422); // not approved yet
    }

    /** Fake OpenAI: embeddings come back one unit vector per input, the chat answer is the given JSON. */
    private function fakeArchive(string $chat): void
    {
        Http::swap(new Factory);
        Http::fake(function ($request) use ($chat) {
            if (str_contains($request->url(), 'embeddings')) {
                $n = count($request['input']);

                return Http::response(['data' => array_map(fn ($i) => ['index' => $i, 'embedding' => array_merge([1.0], array_fill(0, 383, 0.0))], range(0, $n - 1)), 'usage' => ['prompt_tokens' => 5]]);
            }

            return Http::response(['choices' => [['message' => ['content' => $chat]]]]);
        });
    }

    public function test_long_texts_and_transcripts_are_cut_into_pieces_and_embedded_once(): void
    {
        $this->fakeArchive('x');
        $this->in(function () {
            Setting::put('embeddings_enabled', true);
            $post = Content::create(['title' => 'Long', 'master_text' => implode(' ', array_fill(0, 450, 'word'))]);
            ContentTranscript::create(['content_id' => $post->id, 'content_copy_id' => 1, 'kind' => 'standard', 'text' => implode(' ', array_fill(0, 300, 'said'))]);
            $this->assertSame(2, SourceIndex::remaining()); // the long post and its transcript
            $this->assertSame(2, app(SourceIndex::class)->run(app(Embedder::class)));
            $this->assertSame([3, 2], [DB::table('source_chunks')->whereNull('transcript_id')->count(), DB::table('source_chunks')->whereNotNull('transcript_id')->count()]);
            $this->assertSame(0, SourceIndex::remaining()); // unchanged text is not sent again
        });
    }

    public function test_the_whole_archive_is_grouped_and_the_ai_places_groups_in_chapters(): void
    {
        $this->fakeArchive(json_encode(['promise' => 'All of it', 'chapters' => [['title' => 'A', 'groups' => ['G1'], 'treatment' => 'develop'], ['title' => 'B', 'groups' => ['G2'], 'posts' => [5], 'treatment' => 'keep']]]));
        $this->in(function () {
            Setting::put('embeddings_enabled', true);
            foreach ([4 => 'Four', 5 => 'Five'] as $i => $t) {
                Content::create(['title' => $t, 'master_text' => 'About '.$t.'.']); // posts 4 and 5; 5 is not indexed
            }
            $near = fn (int $axis) => json_encode(array_map(fn ($i) => $i === $axis ? 1.0 : 0.0, range(0, 383)));
            foreach ([1 => 0, 2 => 0, 3 => 1, 4 => 1] as $id => $axis) {
                DB::table('post_embeddings')->insert(['content_id' => $id, 'model' => 'm', 'text_hash' => 'h', 'embedding' => $near($axis), 'created_at' => now(), 'updated_at' => now()]);
            }
            $found = app(Archive::class)->groups([]);
            $this->assertEqualsCanonicalizing([[3, 4], [1, 2]], array_map(fn ($g) => collect($g)->sort()->values()->all(), array_values($found['groups'])));
            $this->assertSame([5], $found['loose']); // not indexed: still shown to the AI, by title
            app(Outliner::class)->propose(Book::first());
            $this->assertSame(5, collect(BookOutline::all())->flatMap->postIds()->unique()->count()); // nothing is left out
            $this->assertSame(['mode' => 'archive', 'total' => 5, 'seen' => 5, 'indexed' => 4, 'placed' => 5], Outliner::coverage());
        });
        Http::assertSent(fn ($r) => str_contains(json_encode($r->data()), 'G1 |'));
    }

    public function test_a_chapter_from_the_outline_is_written_with_passages_from_the_whole_archive(): void
    {
        $this->fakeArchive('A chapter text.');
        $this->in(function () {
            Setting::put('embeddings_enabled', true);
            $axis = json_encode(array_merge([1.0], array_fill(0, 383, 0.0)));
            $far = json_encode(array_merge([0.0, 1.0], array_fill(0, 382, 0.0)));
            DB::table('source_chunks')->insert([
                ['content_id' => 2, 'transcript_id' => 7, 'position' => 0, 'text' => 'ARCHIVE-PASSAGE about money', 'text_hash' => 'h', 'embedding' => $axis, 'created_at' => now(), 'updated_at' => now()],
                ['content_id' => 3, 'transcript_id' => null, 'position' => 0, 'text' => 'FAR-AWAY-PASSAGE', 'text_hash' => 'h', 'embedding' => $far, 'created_at' => now(), 'updated_at' => now()],
            ]);
            Outliner::store(Book::first(), 'P', [['title' => 'First', 'brief' => 'a', 'posts' => [1], 'treatment' => 'develop']]);
            app(Builder::class)->start(1);
            $this->runBuild();
            $sent = Http::recorded()->map(fn ($r) => json_encode($r[0]->data()))->implode(' ');
            $this->assertStringContainsString('ARCHIVE-PASSAGE', $sent);
            $this->assertStringNotContainsString('FAR-AWAY-PASSAGE', $sent); // below the threshold: not added
            $this->assertStringContainsString('also drew on CNT-2', (string) DB::table('content_versions')->orderByDesc('id')->value('note'));
        });
    }
}
