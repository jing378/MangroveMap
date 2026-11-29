<?php

namespace Tests\Feature;

use App\Models\AdminActionRequest;
use App\Models\Delineation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Super admins land on their own console; the regular admin dashboard is for regular admins. */
class SuperAdminConsoleTest extends TestCase
{
    use RefreshDatabase;

    private function pendingDeleteRequest(User $admin): Delineation
    {
        $delineation = Delineation::forceCreate([
            'user_id' => User::factory()->create(['role' => 'end_user'])->id,
            'name' => 'Sogod Bay Stand',
            'features' => [['type' => 'area', 'coords' => [[10.1, 125.1], [10.1, 125.2], [10.2, 125.2]], 'genera' => ['Rhizophora']]],
            'is_approved' => true,
            'approved_at' => now(),
        ]);
        $this->actingAs($admin)->delete(route('admin.map-layers.delineations.destroy', $delineation));

        return $delineation;
    }

    public function test_super_admin_dashboard_is_the_console_with_approvals_health_and_team(): void
    {
        $super = User::factory()->create(['role' => 'super_admin', 'name' => 'Lead Super']);
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Regular Ana']);
        $this->pendingDeleteRequest($admin);

        // Their old dashboard address sends them to the console at its own URL.
        $this->actingAs($super)->get(route('admin.dashboard'))->assertRedirect(route('super-admin.console'));
        $this->assertSame(url('/super-admin/console'), route('super-admin.console'));

        $this->get(route('super-admin.console'))
            ->assertOk()
            ->assertViewIs('admin.super-console')
            ->assertSee('System console')
            ->assertSee('Waiting for your decision')
            ->assertSee('Sogod Bay Stand')
            ->assertSee('System health')
            ->assertSee('Regular Ana')
            ->assertSee('You are the only super administrator')
            ->assertDontSee('Platform Overview')
            ->assertDontSee('Delineation Contributors');
    }

    public function test_regular_admins_keep_their_dashboard_and_cannot_open_the_console(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewIs('admin.dashboard')
            ->assertDontSee('System console');
        $this->get(route('super-admin.console'))->assertRedirect(route('admin.dashboard'));
    }

    public function test_deciding_from_the_console_returns_to_it(): void
    {
        $super = User::factory()->create(['role' => 'super_admin']);
        $admin = User::factory()->create(['role' => 'admin']);
        $delineation = $this->pendingDeleteRequest($admin);
        $request = AdminActionRequest::sole();

        $this->actingAs($super)
            ->post(route('admin.approvals.approve', $request), ['return_to' => 'console'])
            ->assertRedirect(route('super-admin.console'));

        $this->assertModelMissing($delineation);
        $this->assertSame(AdminActionRequest::APPROVED, $request->fresh()->status);
        $this->get(route('super-admin.console'))->assertSee('Recent decisions')->assertSee('Approved');
    }
}
