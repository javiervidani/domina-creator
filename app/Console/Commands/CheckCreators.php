<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Tenancy\Tenancy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

// Read-only. Shows, for every creator, that they have their own schema and role, that the app login can enter it (or that it is
// locked on purpose), and that their migrations are up to date. It also finds schemas that belong to nobody. It prints ids only,
// never names, emails or data. Exit code 1 when something is wrong, so it can be scheduled or watched.
class CheckCreators extends Command
{
    protected $signature = 'creators:check';

    protected $description = 'Check that every creator has their own schema, role and migrations (read-only)';

    public function handle(Tenancy $tenancy): int
    {
        $names = array_map(fn ($f) => basename($f, '.php'), glob(database_path('migrations/creator/*.php')));
        $files = count($names);
        $creators = DB::table('public.creators')->orderBy('id')->pluck('id');
        $tenants = Tenant::pluck('status', 'creator_id');
        $schemas = collect(DB::select("select nspname as n from pg_namespace where nspname like 'creator\\_%'"))->pluck('n')->all();
        $roles = collect(DB::select("select rolname as n from pg_roles where rolname like 'creator\\_%'"))->pluck('n')->all();
        $member = collect(DB::select('select r.rolname as n from pg_auth_members m join pg_roles r on r.oid = m.roleid join pg_roles u on u.oid = m.member where u.rolname = current_user'))->pluck('n')->all();

        $rows = [];
        $problems = 0;
        foreach ($creators as $id) {
            $name = 'creator_'.$id;
            $status = $tenants[$id] ?? null;
            $has = ['schema' => in_array($name, $schemas, true), 'role' => in_array($name, $roles, true), 'enter' => in_array($name, $member, true)];
            $locked = $status === 'pending_deletion'; // locked on purpose: the app login is not a member
            $migrations = '-';
            if ($status === 'active' && $has['schema'] && $has['enter']) {
                try {
                    // Compared by name: a migration file that was deleted and replaced stays listed as applied, which is fine.
                    $applied = $tenancy->run($id, fn () => DB::table('migrations')->pluck('migration')->all());
                    $done = $files - count(array_diff($names, $applied));
                    $migrations = $done === $files ? "{$done}/{$files} ok" : "{$done}/{$files} BEHIND";
                } catch (Throwable) {
                    $migrations = 'cannot read';
                }
            }
            $ok = $status !== null && $has['schema'] && $has['role'] && ($locked ? ! $has['enter'] : $has['enter']) && ! str_contains($migrations, 'BEHIND') && $migrations !== 'cannot read';
            $problems += $ok ? 0 : 1;
            $rows[] = [$id, $status ?? 'NO TENANT ROW', $has['schema'] ? 'yes' : 'MISSING', $has['role'] ? 'yes' : 'MISSING', $locked ? 'locked' : ($has['enter'] ? 'yes' : 'NO'), $migrations, $ok ? 'ok' : 'PROBLEM'];
        }
        $this->table(['creator', 'status', 'own schema', 'own role', 'app can enter', 'migrations', ''], $rows);

        // A schema with no creator is leftover data nobody owns.
        $orphans = array_values(array_filter($schemas, fn ($s) => ! $creators->contains((int) substr($s, 8))));
        foreach ($orphans as $orphan) {
            $this->warn("Schema {$orphan} belongs to no creator.");
        }
        $problems += count($orphans);

        $this->line($creators->count().' creators, '.count($schemas).' creator schemas, '.$problems.' problem'.($problems === 1 ? '' : 's').'.');

        return $problems ? self::FAILURE : self::SUCCESS;
    }
}
