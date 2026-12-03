<?php

namespace Tests\Feature;

use App\Ai\AiException;
use App\Books\FlowRunner;
use App\Books\Memory\Context;
use App\Books\Memory\Digester;
use App\Models\AiKey;
use App\Models\Book;
use App\Models\BookChapter;
use App\Models\BookMemory;
use App\Models\BookRunStep;
use App\Models\Content;
use App\Models\Creator;
use App\Models\CreatorMember;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CreatorDeletion;
use App\Tenancy\Provisioner;
use App\Tenancy\Tenancy;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

// PostgreSQL only. Fake AI answers only, no real key and no real text. Makes its own creator and removes it.
class BookMemoryTest extends TestCase
{
    private Creator $creator;

    private const NOTES = ['summary' => 'Sleep is where recovery happens.', 'concepts' => [['term' => 'Sleep debt', 'note' => 'what builds up when you skip rest']], 'threads' => ['Why do dreams matter?']];

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL only.');
        }
        $user = User::create(['name' => 'Mem', 'email' => 'mem'.uniqid().'@example.test', 'password' => 'a-long-password']);
        $this->creator = Creator::create(['name' => 'Mem']);
        CreatorMember::create(['user_id' => $user->id, 'creator_id' => $this->creator->id]);
        app(Provisioner::class)->provision($this->creator->id);
        $this->in(function () {
            Book::create(['title' => 'Test']);
            AiKey::create(['provider' => 'openai', 'api_key' => 'sk-fake', 'default_model' => 'm', 'enabled' => true, 'is_default' => true]);
            Content::create(['title' => 'Post one', 'master_text' => 'A post about sleep.']);
        });
        Http::fake(['api.openai.com/*' => Http::response(['choices' => [['message' => ['content' => json_encode(self::NOTES)]]]])]);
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

    /** A saved chapter: a Content (article) in the book, made from post 1. */
    private function chapter(string $title, string $text, int $position): BookChapter
    {
        $c = Content::create(['title' => $title, 'master_text' => $text, 'kind' => 'article', 'status' => 'draft']);

        return BookChapter::create(['book_id' => Book::first()->id, 'content_id' => $c->id, 'source_content_id' => 1, 'source_ids' => '1', 'position' => $position]);
    }

    public function test_the_answer_is_read_even_in_a_code_fence_and_a_bad_one_is_refused(): void
    {
        $this->assertSame('Sleep is where recovery happens.', Digester::parse("```json\n".json_encode(self::NOTES)."\n```")['summary']);
        $this->assertCount(1, Digester::parse(json_encode(self::NOTES))['concepts']);
        $this->expectException(RuntimeException::class);
        Digester::parse('Here are my notes: sleep is good.');
    }

    public function test_a_chapter_is_remembered_with_the_post_id_and_the_creators_notes_survive_a_refresh(): void
    {
        $this->in(function () {
            $ch = $this->chapter('Sleep', 'Sleep text.', 1);
            $m = app(Digester::class)->run($ch);
            $this->assertSame('ready', $m->status);
            $this->assertSame([1], $m->meta['posts']);
            $this->assertSame('Sleep debt', $m->meta['concepts'][0]['term']);
            $this->assertSame(sha1('Sleep text.'), $m->text_hash);

            $m->update(['meta' => ['comments' => ['Mention my grandmother here.']] + $m->meta]);
            $again = app(Digester::class)->run($ch);
            $this->assertSame(['Mention my grandmother here.'], $again->meta['comments']);
            $this->assertSame(1, BookMemory::count());
        });
    }

    public function test_a_failed_digest_is_stored_on_the_row_and_does_not_throw(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'Rate limit']], 429)]);
        $this->in(function () {
            $m = app(Digester::class)->run($this->chapter('Sleep', 'Sleep text.', 1));
            $this->assertSame('failed', $m->status);
            $this->assertStringContainsString('Rate limit', (string) $m->error);
        });
    }

    public function test_the_context_lists_the_chapters_in_order_with_ideas_open_threads_and_the_ending(): void
    {
        $this->in(function () {
            $this->chapter('Money', 'Second text.', 2);
            $first = $this->chapter('Sleep', 'Sleep text '.implode(' ', range(1, 200)), 1);
            foreach (BookChapter::all() as $ch) {
                app(Digester::class)->run($ch);
            }
            $block = app(Context::class)->block($first->book_id, [1]);
            $this->assertLessThan(strpos($block, '2. Money'), strpos($block, '1. Sleep'));
            $this->assertStringContainsString('Sleep debt: what builds up when you skip rest (chapter', $block);
            $this->assertStringContainsString('Why do dreams matter? (chapter', $block);
            $this->assertStringContainsString('Second text.', $block); // the last chapter in the book ends the block
            $this->assertSame('', app(Context::class)->block(999, [1]));
        });
    }

    public function test_a_run_gets_the_context_step_only_when_the_book_has_memory_and_the_plan_receives_it(): void
    {
        $this->in(function () {
            $this->assertSame(['plan', 'draft', 'check'], BookRunStep::where('run_id', app(FlowRunner::class)->start(Book::first(), [1], $this->runOptions())->id)->orderBy('position')->pluck('key')->all());
            app(Digester::class)->run($this->chapter('Sleep', 'Sleep text.', 1));
            $run = app(FlowRunner::class)->start(Book::first(), [1], $this->runOptions());
            $this->assertSame(['context', 'plan', 'draft', 'check'], BookRunStep::where('run_id', $run->id)->orderBy('position')->pluck('key')->all());
            app(FlowRunner::class)->advanceAll($run);
        });
        Http::assertSent(fn (Request $r) => str_contains(json_encode($r->data()), 'The book so far') && str_contains(json_encode($r->data()), '<earlier>'));
    }

    private function runOptions(): array
    {
        return ['mode' => 'auto', 'pauses' => [], 'prompt' => 'Develop it', 'times' => 3, 'use_style' => false];
    }

    public function test_removing_a_chapter_removes_its_notes(): void
    {
        $this->in(function () {
            $ch = $this->chapter('Sleep', 'Sleep text.', 1);
            app(Digester::class)->run($ch);
            $ch->delete();
            $this->assertSame(0, BookMemory::count());
        });
    }
}
