<?php

namespace Tests\Feature;

use App\Books\Outline\Builder;
use App\Books\Outline\Outliner;
use App\Models\AiKey;
use App\Models\Book;
use App\Models\BookChapter;
use App\Models\BookOutline;
use App\Models\Content;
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
}
