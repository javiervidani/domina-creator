<?php

namespace Tests\Feature;

use App\Books\Refiner;
use App\Models\AiKey;
use App\Models\BookDraft;
use App\Models\BookRefinement;
use App\Models\Content;
use App\Models\Creator;
use App\Models\CreatorMember;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CreatorDeletion;
use App\Tenancy\Provisioner;
use App\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

// PostgreSQL only. Fake AI answers only: no real key and no real text. Makes its own creator and removes it.
class RefinerTest extends TestCase
{
    private Creator $creator;

    private const BODY = "First paragraph.\n\nSecond paragraph.\n\n[[a story]]\n\nLast paragraph.";

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL only.');
        }
        $user = User::create(['name' => 'Ref', 'email' => 'ref'.uniqid().'@example.test', 'password' => 'a-long-password']);
        $this->creator = Creator::create(['name' => 'Ref']);
        CreatorMember::create(['user_id' => $user->id, 'creator_id' => $this->creator->id]);
        app(Provisioner::class)->provision($this->creator->id);
        $this->in(function () {
            Content::create(['title' => 'Post', 'master_text' => 'A short post.']);
            AiKey::create(['provider' => 'openai', 'api_key' => 'sk-fake', 'default_model' => 'm', 'enabled' => true, 'is_default' => true]);
            BookDraft::create(['book_id' => 1, 'source_content_id' => 1, 'task' => 'expand', 'prompt' => 'x', 'times' => 3, 'provider' => 'openai', 'model' => 'm', 'status' => 'ready', 'body' => self::BODY]);
        });
        Http::fake(['api.openai.com/*' => Http::response(['choices' => [['message' => ['content' => 'Expanded second paragraph.']]]])]);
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

    public function test_a_proposal_changes_nothing_until_applied_and_the_last_change_can_be_undone(): void
    {
        $refiner = app(Refiner::class);
        $id = $this->in(fn () => $refiner->request(BookDraft::find(1), 'expand', 1, 'warmer')->id);
        $this->in(fn () => $refiner->generate(BookRefinement::find($id)));
        $this->assertSame(self::BODY, $this->in(fn () => BookDraft::find(1)->body));
        Http::assertSent(fn ($r) => str_contains($r['messages'][1]['content'], 'Paragraph to work on (number 2)') && str_contains($r['messages'][1]['content'], 'warmer'));

        $this->in(fn () => $refiner->apply(BookRefinement::find($id)));
        $body = $this->in(fn () => BookDraft::find(1)->body);
        $this->assertStringContainsString('Expanded second paragraph.', $body);
        $this->assertStringStartsWith('First paragraph.', $body);

        $this->in(fn () => $refiner->undo(BookDraft::find(1)));
        $this->assertSame(self::BODY, $this->in(fn () => BookDraft::find(1)->body));
    }

    public function test_remove_needs_no_ai_and_continue_adds_a_paragraph_at_the_end(): void
    {
        $refiner = app(Refiner::class);
        $this->in(fn () => $refiner->request(BookDraft::find(1), 'remove', 2, null));
        $this->assertStringNotContainsString('[[a story]]', $this->in(fn () => BookDraft::find(1)->body));
        Http::assertNothingSent();

        $id = $this->in(fn () => $refiner->request(BookDraft::find(1), 'continue', null, null)->id);
        $this->in(fn () => $refiner->generate(BookRefinement::find($id)));
        $this->in(fn () => $refiner->apply(BookRefinement::find($id)));
        $this->assertStringEndsWith('Expanded second paragraph.', $this->in(fn () => BookDraft::find(1)->body));
    }

    public function test_one_change_at_a_time_and_never_on_a_saved_draft(): void
    {
        $refiner = app(Refiner::class);
        $this->in(fn () => $refiner->request(BookDraft::find(1), 'shorten', 0, null));
        try {
            $this->in(fn () => $refiner->request(BookDraft::find(1), 'rewrite', 1, null));
            $this->fail('expected a RuntimeException');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('still working', $e->getMessage());
        }

        $this->in(fn () => BookRefinement::query()->delete());
        $this->in(fn () => BookDraft::find(1)->update(['saved_content_id' => 5]));
        $this->expectException(RuntimeException::class);
        $this->in(fn () => $refiner->request(BookDraft::find(1), 'rewrite', 0, null));
    }

    public function test_an_extra_action_adds_a_paragraph_after_the_chosen_one(): void
    {
        $refiner = app(Refiner::class);
        $id = $this->in(fn () => $refiner->request(BookDraft::find(1), 'exercise', 1, null)->id);
        $this->in(fn () => $refiner->generate(BookRefinement::find($id)));
        $this->in(fn () => $refiner->apply(BookRefinement::find($id)));

        $paragraphs = Refiner::paragraphs($this->in(fn () => BookDraft::find(1)->body));
        $this->assertCount(5, $paragraphs);
        $this->assertSame('Second paragraph.', $paragraphs[1]);
        $this->assertSame('Expanded second paragraph.', $paragraphs[2]); // the fake answer, right after paragraph 2
    }
}
