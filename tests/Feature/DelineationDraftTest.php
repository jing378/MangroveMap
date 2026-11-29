<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

class DelineationDraftTest extends TestCase
{
    use RefreshDatabase;

    private string $sessionId;

    /**
     * Acting as a browser: the same session cookie on every request. The draft is stored under the login
     * session's id, and the test client would otherwise start a new session for each request.
     */
    private function browser(User $user): static
    {
        $this->sessionId ??= Str::random(40);

        return $this->actingAs($user)->withCredentials()->withCookie(config('session.cookie'), $this->sessionId);
    }

    private function area(): array
    {
        return [
            'type' => 'area',
            'coords' => [[10.1, 125.0], [10.1, 125.01], [10.11, 125.01], [10.1, 125.0]],
            'genera' => ['Rhizophora'],
            'notes' => 'Visited at low tide',
        ];
    }

    public function test_draft_is_kept_for_this_login_and_read_back(): void
    {
        $user = User::factory()->create(['role' => 'end_user']);

        $this->browser($user)->getJson(route('delineations.draft.show'))
            ->assertOk()->assertJson(['draft' => null]);

        $this->browser($user)->putJson(route('delineations.draft.update'), ['features' => [$this->area()]])
            ->assertOk()->assertJsonStructure(['saved_at']);

        $this->browser($user)->getJson(route('delineations.draft.show'))
            ->assertOk()
            ->assertJsonPath('draft.features.0.type', 'area')
            ->assertJsonPath('draft.features.0.genera.0', 'Rhizophora')
            ->assertJsonPath('draft.features.0.notes', 'Visited at low tide');

        $this->browser($user)->deleteJson(route('delineations.draft.destroy'))->assertOk();
        $this->browser($user)->getJson(route('delineations.draft.show'))->assertJson(['draft' => null]);
    }

    public function test_signing_out_deletes_the_draft(): void
    {
        $user = User::factory()->create(['role' => 'end_user']);

        $this->browser($user)->putJson(route('delineations.draft.update'), ['features' => [$this->area()]])->assertOk();
        $key = 'delineation-draft:'.hash('sha256', $this->sessionId.'|'.$user->id);
        $this->assertNotNull(Cache::get($key));

        $this->withCookie(config('session.cookie'), $this->sessionId)->post(route('logout'));

        // Deleted, not just out of reach of the next login.
        $this->assertNull(Cache::get($key));
        $this->browser($user)->getJson(route('delineations.draft.show'))->assertJson(['draft' => null]);
    }

    public function test_draft_is_not_kept_in_the_session_payload(): void
    {
        // Every request writes the whole session back when it ends, so a draft kept there could be
        // overwritten by a request that started before it was saved (e.g. the notification poll).
        $user = User::factory()->create(['role' => 'end_user']);

        $this->browser($user)->putJson(route('delineations.draft.update'), ['features' => [$this->area()]])->assertOk();

        $this->assertStringNotContainsString('Visited at low tide', serialize(session()->all()));
    }

    public function test_draft_of_another_account_is_not_returned(): void
    {
        $owner = User::factory()->create(['role' => 'end_user']);
        $other = User::factory()->create(['role' => 'end_user']);

        $this->browser($owner)->putJson(route('delineations.draft.update'), ['features' => [$this->area()]])->assertOk();

        $this->browser($other)->getJson(route('delineations.draft.show'))->assertJson(['draft' => null]);
    }

    public function test_invalid_shapes_are_refused_and_guests_cannot_use_it(): void
    {
        $user = User::factory()->create(['role' => 'expert']);

        $this->browser($user)->putJson(route('delineations.draft.update'), ['features' => [['type' => 'circle', 'coords' => [1]]]])
            ->assertStatus(422);

        auth()->logout();
        $this->getJson(route('delineations.draft.show'))->assertStatus(401);
    }

    public function test_logout_question_warns_about_the_draft(): void
    {
        $user = User::factory()->create(['role' => 'end_user']);

        $this->browser($user)->putJson(route('delineations.draft.update'), ['features' => [$this->area()]])->assertOk();

        $this->browser($user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Your unsaved delineation draft will be lost', false);
    }

    public function test_delineate_page_shows_the_draft_warning(): void
    {
        $user = User::factory()->create(['role' => 'end_user']);

        $this->browser($user)->get(route('delineate'))
            ->assertOk()
            // Set on <body> by the server, so the Summary panel is hidden from the first paint (no flash).
            ->assertSee('<body  data-page="delineate"', false)
            ->assertSee('delineationDraftChip', false)
            ->assertSee('lost when you sign out', false);
    }
}
