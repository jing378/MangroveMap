<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cloudflare (the tunnel) swaps email addresses for "[email protected]" until its own script restores them.
 * Emails inside <!--email_off--> ... <!--/email_off--> are left alone, so they show at once.
 */
class CloudflareEmailOffTest extends TestCase
{
    use RefreshDatabase;

    public function test_sidebar_email_is_skipped_by_cloudflare(): void
    {
        $resident = User::factory()->create(['role' => 'end_user', 'email' => 'rosa@example.com']);

        $this->actingAs($resident)->get(route('guide'))
            ->assertOk()
            ->assertSee('<!--email_off-->rosa@example.com<!--/email_off-->', false);
    }

    public function test_admin_users_list_emails_are_skipped_by_cloudflare(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'boss@example.com']);
        User::factory()->create(['role' => 'end_user', 'email' => 'juan@example.com']);

        $this->actingAs($admin)->get(route('admin.users'))
            ->assertOk()
            ->assertSee('<!--email_off-->juan@example.com<!--/email_off-->', false)
            ->assertSee('<!--email_off-->boss@example.com<!--/email_off-->', false);
    }
}
