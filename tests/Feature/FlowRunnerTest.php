<?php

namespace Tests\Feature;

use App\Books\FlowRunner;
use App\Models\AiKey;
use App\Models\Book;
use App\Models\BookRun;
use App\Models\BookRunStep;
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
use Tests\TestCase;

// PostgreSQL only. Fake AI answers only: no real key and no real post text. Makes its own creator and removes it.
class FlowRunnerTest extends TestCase
{
    private Creator $creator;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL only.');
        }
        $user = User::create(['name' => 'Flow', 'email' => 'flow'.uniqid().'@example.test', 'password' => 'a-long-password']);
        $this->creator = Creator::create(['name' => 'Flow']);
        CreatorMember::create(['user_id' => $user->id, 'creator_id' => $this->creator->id]);
        app(Provisioner::class)->provision($this->creator->id);
        app(Tenancy::class)->run($this->creator->id, function () {
            Book::create(['title' => 'Test']);
            AiKey::create(['provider' => 'openai', 'api_key' => 'sk-fake', 'default_model' => 'm', 'enabled' => true, 'is_default' => true]);
            foreach ([1, 2, 3] as $i) {
                Content::create(['title' => "Post $i", 'master_text' => "Text of post $i"]);
            }
        });
        Http::fake(['api.openai.com/*' => Http::response(['choices' => [['message' => ['content' => 'Chapter text [[a story]]']]]])]);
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

    private function start(int|array $source, string $mode, array $pauses = []): BookRun
    {
        return $this->in(fn () => app(FlowRunner::class)->start(Book::first(), (array) $source, ['mode' => $mode, 'pauses' => $pauses, 'prompt' => 'Develop it', 'times' => 3, 'use_style' => false]));
    }

    private function runState(BookRun $run): string
    {
        return $this->in(fn () => BookRun::find($run->id)->status.':'.BookRunStep::where('run_id', $run->id)->orderBy('position')->pluck('status')->implode(','));
    }

    public function test_step_by_step_waits_after_every_step_and_auto_runs_through(): void
    {
        $runner = app(FlowRunner::class);
        $step = $this->start(1, 'step');
        $this->assertSame('running', $step->status);
        $this->in(fn () => $runner->advanceAll($step));
        $this->assertSame('waiting:done,pending,pending', $this->runState($step));
        $this->in(fn () => $runner->proceed($step->refresh()));
        $this->in(fn () => $runner->advanceAll($step));
        $this->assertSame('waiting:done,done,pending', $this->runState($step));
        $this->in(fn () => $runner->proceed($step->refresh()));
        $this->in(fn () => $runner->advanceAll($step));
        $this->assertSame('done:done,done,done', $this->runState($step));

        $auto = $this->start(2, 'auto');
        $this->in(fn () => $runner->advanceAll($auto));
        $this->assertSame('done:done,done,done', $this->runState($auto));
    }

    public function test_auto_pauses_only_where_asked_and_stop_is_final(): void
    {
        $runner = app(FlowRunner::class);
        $run = $this->start(3, 'auto', ['plan']);
        $this->in(fn () => $runner->advanceAll($run));
        $this->assertSame('waiting:done,pending,pending', $this->runState($run));

        $other = $this->start(1, 'auto');
        $this->in(fn () => $runner->stop($other));
        $this->in(fn () => $runner->advanceAll($other));
        $this->assertSame('stopped:pending,pending,pending', $this->runState($other));
    }

    public function test_a_failed_step_stops_the_run_and_redo_tries_it_again(): void
    {
        $runner = app(FlowRunner::class);
        Http::swap(new \Illuminate\Http\Client\Factory); // drop the stub from setUp
        Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'bad']], 401)]);
        $run = $this->start(1, 'auto');
        $this->in(fn () => $runner->advanceAll($run));
        $this->assertSame('failed:failed,pending,pending', $this->runState($run));

        app()->forgetInstance(\Illuminate\Http\Client\Factory::class);
        \Illuminate\Support\Facades\Facade::clearResolvedInstance(\Illuminate\Http\Client\Factory::class);
        Http::fake(['api.openai.com/*' => Http::response(['choices' => [['message' => ['content' => 'ok']]]])]);
        $this->in(fn () => $runner->redo($run->refresh()));
        $this->in(fn () => $runner->advanceAll($run));
        $this->assertSame('done:done,done,done', $this->runState($run));
    }

    public function test_a_run_held_by_another_runner_is_left_alone(): void
    {
        $run = $this->start(1, 'auto');
        $this->in(fn () => BookRun::whereKey($run->id)->update(['locked_until' => now()->addMinutes(3)]));

        $this->assertFalse($this->in(fn () => app(FlowRunner::class)->advance($run->refresh())));
        $this->assertSame('running:pending,pending,pending', $this->runState($run));
    }

    public function test_several_posts_are_joined_into_one_run_with_one_plan_and_one_draft(): void
    {
        $runner = app(FlowRunner::class);
        $run = $this->start([3, 1, 2], 'auto');
        $this->in(fn () => $runner->advanceAll($run));

        $this->assertSame('done:done,done,done', $this->runState($run));
        $this->assertSame('3,1,2', $this->in(fn () => BookRun::find($run->id)->source_ids));
        $this->assertSame('3,1,2', $this->in(fn () => \App\Models\BookDraft::where('run_id', $run->id)->value('source_ids')));
        Http::assertSent(fn ($r) => str_contains($r['messages'][1]['content'], "Text of post 3\n\n---\n\nText of post 1\n\n---\n\nText of post 2")
            && str_contains($r['messages'][0]['content'], '3 separate posts'));
        Http::assertSentCount(2); // one plan and one draft, not one of each per post

        // The same posts again revise the draft (no new plan); a different set starts fresh.
        $again = $this->start([3, 1, 2], 'auto');
        $other = $this->start([1, 2], 'auto');
        $this->assertSame('running:pending,pending', $this->runState($again));
        $this->assertSame('running:pending,pending,pending', $this->runState($other));
    }
}
