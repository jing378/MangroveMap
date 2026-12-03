<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserGuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/guide')->assertRedirect('/login');
    }

    public function test_resident_sees_resident_sections_only(): void
    {
        $resident = User::factory()->create(['role' => 'end_user']);

        $this->actingAs($resident)->get('/guide')
            ->assertOk()
            ->assertSee('id="delineate"', false)
            ->assertSee('id="drone"', false)
            ->assertSee('id="tiles"', false)
            ->assertSee('Confirm &amp; submit for review', false)
            ->assertDontSee('id="review"', false)
            ->assertDontSee('id="admin"', false);
    }

    public function test_expert_sees_expert_sections(): void
    {
        $expert = User::factory()->create(['role' => 'expert']);

        $this->actingAs($expert)->get('/guide')
            ->assertOk()
            ->assertSee('id="review"', false)
            ->assertSee('id="recommendations"', false)
            ->assertDontSee('id="delineate"', false)
            ->assertDontSee('id="admin"', false);
    }

    public function test_admin_sees_every_section(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get('/guide')
            ->assertOk()
            ->assertSee('id="delineate"', false)
            ->assertSee('id="review"', false)
            ->assertSee('id="admin"', false)
            // Admins' cleanup-only Map Layers, and no links into pages they can't open.
            ->assertDontSee('Hide from map')
            ->assertSee('Retry processing')
            ->assertDontSee(route('tile-explorer.page'), false)
            ->assertDontSee(route('drone-imagery.page'), false);
    }

    public function test_guide_describes_current_features(): void
    {
        $resident = User::factory()->create(['role' => 'end_user']);

        $this->actingAs($resident)->get('/guide')
            ->assertOk()
            ->assertSee('Import shapefile')
            ->assertSee('Send to Drone Imagery')
            ->assertSee('Mangrove View')
            ->assertSee('Walk the boundary with your phone')
            ->assertDontSee('JPEG only (Roboflow)')
            ->assertSee(route('tile-explorer.page'), false);
    }
}
