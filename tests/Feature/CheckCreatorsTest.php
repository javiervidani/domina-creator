<?php

namespace Tests\Feature;

use App\Models\Creator;
use App\Models\CreatorMember;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CreatorDeletion;
use App\Tenancy\Provisioner;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// PostgreSQL only. Makes two creators and removes them afterwards.
class CheckCreatorsTest extends TestCase
{
    private array $creators = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL only.');
        }
        foreach ([1, 2] as $i) {
            $user = User::create(['name' => "Chk$i", 'email' => 'chk'.uniqid().'@example.test', 'password' => 'a-long-password']);
            $creator = Creator::create(['name' => "Chk$i"]);
            CreatorMember::create(['user_id' => $user->id, 'creator_id' => $creator->id]);
            app(Provisioner::class)->provision($creator->id);
            $this->creators[] = $creator->id;
        }
    }

    protected function tearDown(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            Tenant::whereIn('creator_id', $this->creators)->update(['status' => 'pending_deletion', 'purge_at' => now()->subMinute()]);
            app(CreatorDeletion::class)->purgeDue();
        }
        parent::tearDown();
    }

    public function test_each_creator_has_their_own_schema_and_role_and_nobody_else_owns_a_schema(): void
    {
        $exit = Artisan::call('creators:check');
        $output = Artisan::output();

        foreach ($this->creators as $id) {
            $this->assertSame(1, preg_match('/\|\s*'.$id.'\s*\|\s*active\s*\|\s*yes\s*\|\s*yes\s*\|\s*yes\s*\|\s*\d+\/\d+ ok/', $output), "creator $id is not fully ok:\n".$output);
        }
        $this->assertStringContainsString('0 problems', $output);
        $this->assertSame(0, $exit);
    }
}
