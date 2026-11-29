<?php

namespace Tests\Feature;

use App\Models\Delineation;
use App\Models\User;
use App\Notifications\AdminAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Super admins are notified about running the system (approval requests), not the admins' day-to-day work. */
class SuperAdminNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private function applicant(): User
    {
        return User::factory()->create([
            'role' => 'end_user',
            'organization' => 'SLSU',
            'expert_application_status' => User::EXPERT_APPLICATION_PENDING,
            'expert_qualifications' => 'Marine biology lecturer.',
            'expert_applied_at' => now(),
        ]);
    }

    public function test_feedback_and_expert_applications_go_to_regular_admins_only(): void
    {
        Notification::fake();
        $super = User::factory()->create(['role' => 'super_admin']);
        $admin = User::factory()->create(['role' => 'admin']);
        $resident = User::factory()->create(['role' => 'end_user']);

        $this->actingAs($resident)
            ->postJson(route('feedback.store'), ['type' => 'bug', 'message' => 'The draw button does nothing.'])
            ->assertCreated();
        $this->applicant()->notifyAdminsOfExpertApplication();

        Notification::assertSentToTimes($admin, AdminAlert::class, 2);
        Notification::assertNotSentTo($super, AdminAlert::class);
    }

    public function test_super_admins_get_them_while_there_is_no_regular_admin(): void
    {
        Notification::fake();
        $super = User::factory()->create(['role' => 'super_admin']);

        $this->applicant()->notifyAdminsOfExpertApplication();

        Notification::assertSentTo($super, AdminAlert::class, fn (AdminAlert $alert) => $alert->type === 'expert_application');
    }

    public function test_approval_requests_go_to_super_admins_only(): void
    {
        $super = User::factory()->create(['role' => 'super_admin']);
        $admin = User::factory()->create(['role' => 'admin']);
        $otherAdmin = User::factory()->create(['role' => 'admin']);
        $delineation = Delineation::forceCreate([
            'user_id' => User::factory()->create(['role' => 'end_user'])->id,
            'name' => 'Sogod Bay Stand',
            'features' => [['type' => 'area', 'coords' => [[10.1, 125.1], [10.1, 125.2], [10.2, 125.2]], 'genera' => ['Rhizophora']]],
            'is_approved' => true,
            'approved_at' => now(),
        ]);

        $this->actingAs($admin)->delete(route('admin.map-layers.delineations.destroy', $delineation));

        $this->assertSame(['approval_request'], $super->notifications()->pluck('data')->pluck('type')->all());
        $this->assertSame(0, $otherAdmin->notifications()->count());

        // Opening the console (or Approvals) marks it seen in the bell; the Approvals badge keeps counting it.
        $this->assertSame(1, $super->unreadNotifications()->count());
        $this->actingAs($super)->get(route('super-admin.console'))
            ->assertOk()
            ->assertSee('1 waiting for approval', false);
        $this->assertSame(0, $super->unreadNotifications()->count());
        $this->assertSame(1, $super->notifications()->count());
    }

    public function test_opening_the_page_that_handles_an_alert_marks_it_read(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $resident = User::factory()->create(['role' => 'end_user']);
        $this->actingAs($resident)
            ->postJson(route('feedback.store'), ['type' => 'bug', 'message' => 'Broken button.'])
            ->assertCreated();
        $this->applicant()->notifyAdminsOfExpertApplication();
        $this->assertSame(2, $admin->unreadNotifications()->count());

        $this->actingAs($admin)->get(route('admin.feedback.index'))->assertOk();
        $this->assertSame(['expert_application'], $admin->unreadNotifications()->get()->pluck('data.type')->all());

        $this->get(route('admin.users'))->assertOk();
        $this->assertSame(0, $admin->unreadNotifications()->count());
    }
}
