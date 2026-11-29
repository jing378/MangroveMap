<?php

namespace Tests\Feature;

use App\Models\Delineation;
use App\Models\DroneImageryLayer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The same mangroves mapped twice while both are pending (e.g. drawn by hand, then flown with a drone) are flagged
 * in the drone review editor and on the map's review panel, so they aren't both approved and counted twice.
 */
class DelineationOverlapWarningTest extends TestCase
{
    use RefreshDatabase;

    /** The drone survey's areas ([lat, lng]). */
    private const SURVEY = [[9.95, 124.05], [9.95, 124.06], [9.96, 124.06], [9.96, 124.05]];

    /** Drawn by hand inside the survey. */
    private const INSIDE = [[9.952, 124.052], [9.952, 124.056], [9.956, 124.056], [9.956, 124.052]];

    /** Somewhere else entirely. */
    private const ELSEWHERE = [[10.2, 124.3], [10.2, 124.31], [10.21, 124.31], [10.21, 124.3]];

    private function area(User $owner, array $coords, array $attributes = []): Delineation
    {
        return Delineation::create([
            'user_id' => $owner->id,
            'name' => 'Hand-drawn stand',
            'features' => [['type' => 'area', 'coords' => $coords, 'genera' => ['Rhizophora']]],
            ...$attributes,
        ]);
    }

    private function layer(User $owner, array $coords): DroneImageryLayer
    {
        $layer = DroneImageryLayer::create([
            'user_id' => $owner->id,
            'name' => 'Survey 2026',
            'status' => 'awaiting_review',
            'source_type' => 'single',
            'bounds' => ['west' => 124.0, 'south' => 9.9, 'east' => 124.1, 'north' => 10.0],
            'preview_path' => 'preview.png',
            'preview_bounds' => ['west' => 124.0, 'south' => 9.9, 'east' => 124.1, 'north' => 10.0],
            'zoom_min' => 12,
            'zoom_max' => 20,
        ]);
        $path = "drone-imagery/processed/{$layer->id}/ai_extent.json";
        Storage::disk('local')->put($path, json_encode(['features' => [['type' => 'area', 'coords' => $coords]]]));
        $layer->update(['segmentation_status' => 'ready', 'segmentation_path' => $path]);

        return $layer->fresh();
    }

    public function test_the_drone_editor_warns_about_pending_areas_the_survey_overlaps(): void
    {
        Storage::fake('local');
        Queue::fake();
        $resident = User::factory()->create(['role' => 'end_user']);
        $neighbour = User::factory()->create(['role' => 'end_user']);
        $expert = User::factory()->create(['role' => 'expert']);
        $mine = $this->area($resident, self::INSIDE);
        $this->area($resident, self::ELSEWHERE, ['name' => 'Far away']);
        $this->area($resident, self::INSIDE, ['name' => 'Rejected', 'is_rejected' => true, 'rejected_at' => now()]);
        // Approved: offered as "Survey of" instead, not warned about.
        $this->area($expert, self::INSIDE, ['name' => 'Approved', 'is_approved' => true, 'approved_at' => now()]);
        // Another resident's pending area: residents never see it.
        $this->area($neighbour, self::INSIDE, ['name' => 'Neighbour']);
        $layer = $this->layer($resident, self::SURVEY);

        $this->actingAs($resident)
            ->get(route('drone-imagery.edit', $layer->id))
            ->assertOk()
            ->assertViewHas('editor', function (array $editor) use ($mine) {
                $overlaps = $editor['pending_overlaps'];

                return count($overlaps) === 1
                    && $overlaps[0]['id'] === $mine->id
                    && $overlaps[0]['own'] === true
                    && $overlaps[0]['status'] === 'pending'
                    && $overlaps[0]['overlap_percent'] > 95; // the hand-drawn area lies inside the survey
            });

        // The layer's own submitted delineation is never listed against itself.
        Delineation::create([
            'user_id' => $resident->id,
            'drone_imagery_layer_id' => $layer->id,
            'source' => Delineation::SOURCE_DRONE,
            'name' => 'Survey 2026',
            'features' => [['type' => 'area', 'coords' => self::SURVEY, 'genera' => ['Rhizophora']]],
        ]);
        $layer->update(['status' => 'ready', 'tiles_path' => "drone-imagery/tiles/{$layer->id}"]);

        $this->actingAs($resident)
            ->get(route('drone-imagery.edit', $layer->id))
            ->assertViewHas('editor', fn (array $editor) => collect($editor['pending_overlaps'])->pluck('id')->all() === [$mine->id]);
    }

    public function test_the_experts_review_panel_lists_what_a_pending_delineation_overlaps(): void
    {
        $resident = User::factory()->create(['role' => 'end_user']);
        $expert = User::factory()->create(['role' => 'expert']);
        $survey = $this->area($resident, self::SURVEY, ['name' => 'Drone survey', 'source' => Delineation::SOURCE_DRONE]);
        $handDrawn = $this->area($resident, self::INSIDE);
        $approved = $this->area($expert, self::ELSEWHERE, ['name' => 'Approved', 'is_approved' => true, 'approved_at' => now()]);

        $records = collect($this->actingAs($expert)->getJson(route('map.delineations'))
            ->assertOk()
            ->json('residentDelineationsForMap'))->keyBy('id');

        $overlaps = $records[$survey->id]['overlaps'];
        $this->assertSame([$handDrawn->id], array_column($overlaps, 'id'));
        $this->assertSame('pending', $overlaps[0]['status']);
        $this->assertSame('Hand-drawn', $overlaps[0]['source']);
        $this->assertGreaterThan(10, $overlaps[0]['overlap_ha']); // the whole hand-drawn area, about 19 ha
        $this->assertSame([$survey->id], array_column($records[$handDrawn->id]['overlaps'], 'id'));

        // Approved delineations carry no warning.
        $approvedRecord = collect($this->actingAs($resident)->getJson(route('map.delineations'))->json('approvedDelineationsForMap'))
            ->firstWhere('id', $approved->id);
        $this->assertSame([], $approvedRecord['overlaps']);
    }
}
