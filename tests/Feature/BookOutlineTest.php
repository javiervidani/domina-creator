<?php

namespace Tests\Feature;

use App\Books\Outline\Outliner;
use App\Models\AiKey;
use App\Models\Book;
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
}
