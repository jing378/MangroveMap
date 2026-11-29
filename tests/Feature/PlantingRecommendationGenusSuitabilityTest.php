<?php

namespace Tests\Feature;

use App\Models\PlantingRecommendation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** One suitability per recommended genus, e.g. Rhizophora highly suitable and Nypa moderately suitable. */
class PlantingRecommendationGenusSuitabilityTest extends TestCase
{
    use RefreshDatabase;

    private const AREA = [[10.0, 124.0], [10.0, 124.01], [10.01, 124.01], [10.0, 124.0]];

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Riverbank',
            'delineation_id' => null,
            'features' => [['type' => 'area', 'coords' => self::AREA]],
            'suitability' => 'highly_suitable',
            'recommended_genera' => ['Nypa', 'Rhizophora'],
            'genus_suitability' => ['Nypa' => 'moderately_suitable', 'Rhizophora' => 'highly_suitable'],
        ], $overrides);
    }

    public function test_each_genus_keeps_its_own_suitability_best_first(): void
    {
        $expert = User::factory()->create(['role' => 'expert']);

        $this->actingAs($expert)
            ->postJson(route('expert.recommendations.store'), $this->payload())
            ->assertCreated()
            ->assertJsonPath('recommendation.suitability', 'highly_suitable')
            ->assertJsonPath('recommendation.genus_ratings.0.genus', 'Rhizophora')
            ->assertJsonPath('recommendation.genus_ratings.0.suitability_label', 'Highly suitable')
            ->assertJsonPath('recommendation.genus_ratings.1.genus', 'Nypa')
            ->assertJsonPath('recommendation.genus_ratings.1.suitability', 'moderately_suitable');

        $this->assertSame(
            ['Nypa' => 'moderately_suitable', 'Rhizophora' => 'highly_suitable'],
            PlantingRecommendation::sole()->genus_suitability
        );
    }

    public function test_area_suitability_is_the_best_genus_rating(): void
    {
        $expert = User::factory()->create(['role' => 'expert']);

        // Sent as "highly", but no genus is rated that high: the area is moderately suitable.
        $this->actingAs($expert)
            ->postJson(route('expert.recommendations.store'), $this->payload([
                'genus_suitability' => ['Nypa' => 'marginally_suitable', 'Rhizophora' => 'moderately_suitable'],
            ]))
            ->assertCreated()
            ->assertJsonPath('recommendation.suitability', 'moderately_suitable');
    }

    public function test_genus_without_a_rating_takes_the_overall_one(): void
    {
        $expert = User::factory()->create(['role' => 'expert']);

        $this->actingAs($expert)
            ->postJson(route('expert.recommendations.store'), $this->payload([
                'suitability' => 'moderately_suitable',
                'genus_suitability' => null,
            ]))
            ->assertCreated()
            ->assertJsonPath('recommendation.genus_ratings.0.suitability', 'moderately_suitable')
            ->assertJsonPath('recommendation.genus_ratings.1.suitability', 'moderately_suitable');
    }

    public function test_not_suitable_is_not_a_genus_rating(): void
    {
        $expert = User::factory()->create(['role' => 'expert']);

        $this->actingAs($expert)
            ->postJson(route('expert.recommendations.store'), $this->payload([
                'genus_suitability' => ['Nypa' => 'not_suitable'],
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('genus_suitability.Nypa');
    }

    public function test_not_suitable_area_has_no_genus_ratings(): void
    {
        $expert = User::factory()->create(['role' => 'expert']);

        $this->actingAs($expert)
            ->postJson(route('expert.recommendations.store'), $this->payload([
                'suitability' => 'not_suitable',
            ]))
            ->assertCreated()
            ->assertJsonPath('recommendation.suitability', 'not_suitable')
            ->assertJsonPath('recommendation.genus_ratings', []);

        $this->assertNull(PlantingRecommendation::sole()->genus_suitability);
    }

    public function test_older_recommendations_rate_every_genus_with_the_area_suitability(): void
    {
        $expert = User::factory()->create(['role' => 'expert']);
        $recommendation = $expert->plantingRecommendations()->create([
            'name' => 'Saved before per-genus ratings',
            'features' => [['type' => 'area', 'coords' => self::AREA]],
            'suitability' => 'marginally_suitable',
            'recommended_genera' => ['Avicennia'],
        ]);

        $this->assertSame(
            [['genus' => 'Avicennia', 'suitability' => 'marginally_suitable', 'suitability_label' => 'Marginally suitable']],
            $recommendation->genusRatings()
        );
    }
}
