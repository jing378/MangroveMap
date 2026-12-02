<?php

namespace Tests\Feature;

use App\Models\AdminActionRequest;
use App\Models\Delineation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** With the super admin layer off (config/admin.php), admins act directly and its pages are hidden. */
class SuperAdminDisabledTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.super_admin_enabled' => false]);
    }

    public function test_super_admin_uses_the_regular_admin_pages(): void
    {
        $super = User::factory()->create(['role' => 'super_admin']);

        $this->assertSame('Administrator', $super->roleLabel());
        $this->assertSame(route('admin.dashboard'), $super->homeRoute());

        $this->actingAs($super)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('<span>MangroveMap Admin</span>', false)
            ->assertDontSee(route('super-admin.console'))
            ->assertDontSee(route('admin.approvals.index'));
        $this->actingAs($super)->get(route('super-admin.console'))->assertNotFound();
        $this->actingAs($super)->get(route('super-admin.system'))->assertNotFound();
    }

    public function test_approvals_are_hidden_from_admins(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.users'))->assertOk()
            ->assertDontSee(route('admin.approvals.index'));
        $this->actingAs($admin)->get(route('admin.approvals.index'))->assertNotFound();
    }

    public function test_regular_admins_delete_runs_without_approval(): void
    {
        User::factory()->create(['role' => 'super_admin']);
        $admin = User::factory()->create(['role' => 'admin']);
        $delineation = Delineation::forceCreate([
            'user_id' => User::factory()->create(['role' => 'end_user'])->id,
            'name' => 'Sogod Bay Stand',
            'features' => [['type' => 'area', 'coords' => [[10.1, 125.1], [10.1, 125.2], [10.2, 125.2]], 'genera' => ['Rhizophora']]],
            'is_approved' => true,
            'approved_at' => now(),
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.map-layers.delineations.destroy', $delineation))
            ->assertSessionHas('success');

        $this->assertModelMissing($delineation);
        $this->assertSame(0, AdminActionRequest::count());
    }
}
