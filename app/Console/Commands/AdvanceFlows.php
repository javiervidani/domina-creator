<?php

namespace App\Console\Commands;

use App\Books\FlowRunner;
use App\Books\Outline\Builder;
use App\Models\BookRun;
use App\Models\Tenant;
use App\Tenancy\Tenancy;
use Illuminate\Console\Command;
use Throwable;

// The background part: every minute (scheduler cron) any run still "running" is moved forward, so a run continues with the
// page closed. No queue worker is needed. A run being worked on by a request is skipped (the runner's lock).
class AdvanceFlows extends Command
{
    protected $signature = 'flows:advance';

    protected $description = 'Move running book flows forward, in every creator workspace';

    public function handle(Tenancy $tenancy, FlowRunner $runner): int
    {
        foreach (Tenant::where('status', 'active')->pluck('creator_id') as $creatorId) {
            try {
                $tenancy->run($creatorId, function () use ($runner) {
                    foreach (BookRun::where('status', 'running')->pluck('id') as $id) {
                        $runner->advanceAll(BookRun::find($id));
                    }
                    app(Builder::class)->tick(); // the outline builder, when the creator started it
                });
            } catch (Throwable $e) {
                report($e); // one creator's problem must not stop the others
            }
        }

        return self::SUCCESS;
    }
}
