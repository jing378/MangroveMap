<?php

namespace Tests\Feature;

use App\Models\AdminActionRequest;
use App\Models\AIModel;
use App\Models\Delineation;
use App\Models\User;
use App\Notifications\AdminAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Super admins manage admins, see System status and approve the regular admins' decisions (AdminActions). */
class SuperAdminApprovalTest extends TestCase
{
    use RefreshDatabase;

    private const AREA = [['type' => 'area', 'coords' => [[10.1, 125.1], [10.1, 125.2], [10.2, 125.2]], 'genera' => ['Rhizophora']]];

    private function delineation(): Delineation
    {
        return Delineation::forceCreate([
            'user_id' => User::factory()->create(['role' => 'end_user'])->id,
            'name' => 'Sogod Bay Stand',
            'features' => self::AREA,
            'is_approved' => true,
            'approved_at' => now(),
        ]);
    }

    private function approvalAlerts(User $user)
    {
        return $user->notifications()->where('type', AdminAlert::class)->get()
            ->filter(fn ($n) => ($n->data['type'] ?? null) === 'approval_request');
    }

    public function test_super_admin_is_an_admin_with_its_own_label_and_home(): void
    {
        $super = User::factory()->create(['role' => 'super_admin']);

        $this->assertTrue($super->isAdmin());
        $this->assertTrue($super->isSuperAdmin());
        $this->assertSame('Super Administrator', $super->roleLabel());
        $this->assertSame(route('super-admin.console'), $super->homeRoute());
        $this->actingAs($super)->get(route('admin.users'))->assertOk();
    }

    public function test_regular_admins_delete_waits_for_approval_and_super_admins_are_notified(): void
    {
        $super = User::factory()->create(['role' => 'super_admin']);
        $admin = User::factory()->create(['role' => 'admin']);
        $delineation = $this->delineation();

        $this->actingAs($admin)
            ->delete(route('admin.map-layers.delineations.destroy', $delineation))
            ->assertSessionHas('info');

        $this->assertModelExists($delineation);
        $request = AdminActionRequest::sole();
        $this->assertSame('delineation.delete', $request->action);
        $this->assertSame(AdminActionRequest::PENDING, $request->status);
        $this->assertSame($admin->id, $request->requested_by);
        $this->assertCount(1, $this->approvalAlerts($super));
        $this->assertCount(0, $this->approvalAlerts($admin), 'Regular admins are not asked to approve.');

        // Asking twice does not make a second request; the row shows that it is waiting.
        $this->delete(route('admin.map-layers.delineations.destroy', $delineation))->assertSessionHas('info');
        $this->assertSame(1, AdminActionRequest::count());
        $this->get(route('admin.map-layers.index'))->assertSee('Awaiting approval');
    }

    public function test_approving_runs_the_action_and_tells_the_requester(): void
    {
        $super = User::factory()->create(['role' => 'super_admin']);
        $admin = User::factory()->create(['role' => 'admin']);
        $delineation = $this->delineation();
        $this->actingAs($admin)->delete(route('admin.map-layers.delineations.destroy', $delineation));
        $request = AdminActionRequest::sole();

        $this->actingAs($super)->get(route('admin.approvals.index'))
            ->assertOk()
            ->assertSee('Delete delineation &quot;Sogod Bay Stand&quot;', false)
            ->assertSee(route('admin.approvals.approve', $request), false);

        $this->post(route('admin.approvals.approve', $request))
            ->assertRedirect(route('admin.approvals.index'))
            ->assertSessionHas('success', 'Delineation "Sogod Bay Stand" deleted.');

        $this->assertModelMissing($delineation);
        $request->refresh();
        $this->assertSame(AdminActionRequest::APPROVED, $request->status);
        $this->assertSame($super->id, $request->decided_by);
        $this->assertCount(0, $this->approvalAlerts($super), 'The bell item goes once the request is decided.');
        $decided = $admin->notifications()->sole();
        $this->assertSame('approval_decided', $decided->data['type']);
        $this->assertSame('Request approved: Delete delineation', $decided->data['title']);
        $this->assertSame('approved', $decided->data['decision']);
        $this->assertDatabaseHas('user_activities', ['user_id' => $super->id, 'activity' => 'Deleted delineation: Sogod Bay Stand']);
    }

    public function test_rejecting_changes_nothing_and_passes_on_the_note(): void
    {
        $super = User::factory()->create(['role' => 'super_admin']);
        $admin = User::factory()->create(['role' => 'admin']);
        $delineation = $this->delineation();
        $this->actingAs($admin)->delete(route('admin.map-layers.delineations.destroy', $delineation));
        $request = AdminActionRequest::sole();

        $this->actingAs($super)
            ->post(route('admin.approvals.reject', $request), ['note' => 'This area is still being surveyed.'])
            ->assertSessionHas('success');

        $this->assertModelExists($delineation);
        $this->assertSame(AdminActionRequest::REJECTED, $request->fresh()->status);
        $this->assertSame('This area is still being surveyed.', $request->fresh()->decision_note);
        $this->assertStringContainsString('This area is still being surveyed.', $admin->notifications()->sole()->data['message']);

        // Decided once only.
        $this->post(route('admin.approvals.approve', $request))->assertSessionHas('error');
        $this->assertModelExists($delineation);
    }

    public function test_only_super_admins_decide_and_only_the_requester_withdraws(): void
    {
        User::factory()->create(['role' => 'super_admin']);
        $admin = User::factory()->create(['role' => 'admin']);
        $otherAdmin = User::factory()->create(['role' => 'admin']);
        $delineation = $this->delineation();
        $this->actingAs($admin)->delete(route('admin.map-layers.delineations.destroy', $delineation));
        $request = AdminActionRequest::sole();

        $this->actingAs($otherAdmin)->post(route('admin.approvals.approve', $request))->assertRedirect(route('admin.dashboard'));
        $this->actingAs($otherAdmin)->post(route('admin.approvals.cancel', $request))->assertForbidden();
        $this->actingAs($otherAdmin)->get(route('admin.approvals.index'))->assertOk()->assertDontSee('Sogod Bay Stand');
        $this->assertSame(AdminActionRequest::PENDING, $request->fresh()->status);

        $this->actingAs($admin)->post(route('admin.approvals.cancel', $request))->assertSessionHas('success');
        $this->assertSame(AdminActionRequest::CANCELLED, $request->fresh()->status);
        $this->assertModelExists($delineation);
    }

    public function test_a_request_for_a_record_deleted_meanwhile_is_closed(): void
    {
        $super = User::factory()->create(['role' => 'super_admin']);
        $admin = User::factory()->create(['role' => 'admin']);
        $delineation = $this->delineation();
        $this->actingAs($admin)->delete(route('admin.map-layers.delineations.destroy', $delineation));
        $request = AdminActionRequest::sole();
        $delineation->delete();

        $this->actingAs($super)->post(route('admin.approvals.approve', $request))->assertSessionHas('error');
        $this->assertSame(AdminActionRequest::CANCELLED, $request->fresh()->status);
    }

    public function test_regular_admins_role_change_waits_but_other_fields_save(): void
    {
        $super = User::factory()->create(['role' => 'super_admin']);
        $admin = User::factory()->create(['role' => 'admin']);
        $resident = User::factory()->create(['role' => 'end_user', 'name' => 'Ana Reyes']);

        $this->actingAs($admin)
            ->put(route('admin.users.update', $resident), ['name' => 'Ana M. Reyes', 'email' => $resident->email, 'role' => 'expert'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('info');

        $this->assertSame('Ana M. Reyes', $resident->fresh()->name);
        $this->assertSame('end_user', $resident->fresh()->role);
        $request = AdminActionRequest::sole();
        $this->assertSame(['role' => 'expert', 'from' => 'end_user'], $request->payload);
        $this->assertSame("Change Ana M. Reyes's role: Resident → Expert", $request->summary());

        $this->actingAs($super)->post(route('admin.approvals.approve', $request))->assertSessionHas('success');
        $this->assertSame('expert', $resident->fresh()->role);
    }

    public function test_regular_admins_cannot_manage_admin_accounts_or_hand_out_admin_access(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $otherAdmin = User::factory()->create(['role' => 'admin']);
        $resident = User::factory()->create(['role' => 'end_user']);

        $this->actingAs($admin)->get(route('admin.users.edit', $otherAdmin))->assertForbidden();
        $this->actingAs($admin)
            ->put(route('admin.users.update', $otherAdmin), ['name' => 'X', 'email' => $otherAdmin->email, 'role' => 'admin'])
            ->assertForbidden();
        $this->actingAs($admin)->delete(route('admin.users.destroy', $otherAdmin))->assertSessionHas('error');

        $this->actingAs($admin)
            ->put(route('admin.users.update', $resident), ['name' => $resident->name, 'email' => $resident->email, 'role' => 'admin'])
            ->assertSessionHasErrors(['role' => 'Only a super administrator can give administrator access.']);

        $this->actingAs($admin)->get(route('admin.users'))
            ->assertSee('Only a super administrator can manage administrator accounts')
            ->assertDontSee(route('admin.users.edit', $otherAdmin), false);

        $this->assertSame(0, AdminActionRequest::count());
        $this->assertModelExists($otherAdmin);
        $this->assertSame('end_user', $resident->fresh()->role);

        // Their own account stays editable (but not their role).
        $this->actingAs($admin)->get(route('admin.users.edit', $admin))->assertOk();
    }

    public function test_super_admin_manages_admins_directly_but_one_super_admin_always_remains(): void
    {
        $super = User::factory()->create(['role' => 'super_admin']);
        $resident = User::factory()->create(['role' => 'end_user']);

        $this->actingAs($super)
            ->put(route('admin.users.update', $resident), ['name' => $resident->name, 'email' => $resident->email, 'role' => 'admin'])
            ->assertSessionHas('success');
        $this->assertSame('admin', $resident->fresh()->role);

        $this->actingAs($super)
            ->put(route('admin.users.update', $super), ['name' => $super->name, 'email' => $super->email, 'role' => 'admin'])
            ->assertSessionHasErrors(['role' => 'You cannot change your own role.']);
        $this->assertSame('super_admin', $super->fresh()->role);

        $this->actingAs($super)->delete(route('admin.users.destroy', $resident))->assertSessionHas('success');
        $this->assertModelMissing($resident);
        $this->assertSame(0, AdminActionRequest::count());
    }

    public function test_regular_admins_model_changes_and_uploads_wait_for_approval(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('models/upload-test.pth', 'weights');
        User::factory()->create(['role' => 'super_admin']);
        $admin = User::factory()->create(['role' => 'admin']);
        $model = AIModel::create([
            'name' => 'U-Net v2',
            'model_type' => 'segmentation',
            'version' => '2',
            'status' => 'completed',
            'model_path' => Storage::disk('local')->path('models/upload-test.pth'),
            'is_active' => true,
        ]);

        $this->actingAs($admin)->post(route('admin.models.deactivate', $model))->assertSessionHas('info');
        $this->actingAs($admin)->delete(route('admin.models.destroy', $model))->assertSessionHas('info');

        $this->assertTrue($model->fresh()->is_active);
        Storage::disk('local')->assertExists('models/upload-test.pth');
        $this->assertEqualsCanonicalizing(['model.deactivate', 'model.delete'], AdminActionRequest::pluck('action')->all());
        $this->actingAs($admin)->get(route('admin.models'))->assertSee('Awaiting approval');
    }

    public function test_without_a_super_admin_requests_wait_and_the_dashboard_says_so(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $delineation = $this->delineation();

        $this->actingAs($admin)
            ->delete(route('admin.map-layers.delineations.destroy', $delineation))
            ->assertSessionHas('info', fn (string $message) => str_contains($message, 'There is no super administrator yet'));

        $this->assertModelExists($delineation);
        $this->get(route('admin.dashboard'))->assertSee('No super administrator');
        $this->get(route('admin.approvals.index'))->assertSee('users:make-super-admin');
    }

    public function test_system_status_is_for_super_admins_only(): void
    {
        $super = User::factory()->create(['role' => 'super_admin']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($super)->get(route('super-admin.system'))
            ->assertOk()
            ->assertSee('Drone imagery queue')
            ->assertSee('Python for the AI models');
        $this->actingAs($super)->get(route('super-admin.console'))->assertSee(route('super-admin.system'), false);

        $this->actingAs($admin)->get(route('super-admin.system'))->assertRedirect(route('admin.dashboard'));
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertDontSee(route('super-admin.system'), false);
        $this->actingAs(User::factory()->create(['role' => 'expert']))->get(route('super-admin.system'))->assertRedirect();
    }

    public function test_the_command_makes_the_first_super_admin(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'lead@example.com']);

        $this->artisan('users:make-super-admin', ['email' => 'lead@example.com'])->assertSuccessful();
        $this->assertSame('super_admin', $admin->fresh()->role);

        $this->artisan('users:make-super-admin', ['email' => 'nobody@example.com'])->assertFailed();
    }
}
