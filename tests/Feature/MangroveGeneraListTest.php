<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\MangroveGenera;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The genus list (MangroveGenera::INFO): the field guide's 19 genera, read by every genus picker. */
class MangroveGeneraListTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_has_the_field_guides_genera_with_the_main_seven_first(): void
    {
        $this->assertSame(
            ['Rhizophora', 'Avicennia', 'Sonneratia', 'Bruguiera', 'Ceriops', 'Xylocarpus', 'Nypa',
                'Acanthus', 'Acrostichum', 'Aegiceras', 'Brownlowia', 'Camptostemon', 'Excoecaria', 'Heritiera',
                'Kandelia', 'Lumnitzera', 'Osbornia', 'Pemphis', 'Scyphiphora'],
            MangroveGenera::names(),
        );
        $this->assertFalse(MangroveGenera::isMore('Rhizophora'));
        $this->assertTrue(MangroveGenera::isMore('Lumnitzera'));
        $this->assertSame(12, MangroveGenera::moreCount());
        $this->assertSame('Tabao', MangroveGenera::localNames()['Lumnitzera']);
        $this->assertArrayNotHasKey('Kandelia', MangroveGenera::localNames(), 'The guide gives Kandelia no local name.');
    }

    public function test_every_photo_exists_and_every_commons_photo_is_credited(): void
    {
        foreach (MangroveGenera::INFO as $genus => $info) {
            $this->assertFileExists(public_path($info['image']), "$genus photo");
            $this->assertNotSame('', $info['credit'], "$genus credit");
            foreach ($info['species'] as $species) {
                foreach (['tree' => $species, 'leaves' => $species['leaves'] ?? null, 'roots' => $species['roots'] ?? null] as $part => $photo) {
                    if (! isset($photo['image'])) {
                        continue;
                    }
                    $this->assertFileExists(public_path($photo['image']), "{$species['name']} $part");
                    // Commons photos carry their own credit and page; the field guide's fall back to SPECIES_CREDIT.
                    if (isset($photo['source'])) {
                        $this->assertStringStartsWith('https://commons.wikimedia.org/wiki/File:', $photo['source']);
                        $this->assertStringStartsWith('Photo: ', $photo['credit']);
                    }
                }
            }
        }
    }

    public function test_the_pickers_offer_every_genus_with_the_rest_behind_more_genera(): void
    {
        $resident = User::factory()->create(['role' => 'end_user']);
        $this->actingAs($resident)->get(route('delineate'))
            ->assertOk()
            ->assertSee('data-genus="Lumnitzera"', false)
            ->assertSee('data-genus="Scyphiphora"', false)
            ->assertSee('data-genus-more-toggle', false)
            ->assertSee('More genera (12)')
            ->assertSee('Lumnitzera <span class="genus-local-name">(Tabao)</span>', false)
            // Kandelia has no local name: no empty "()".
            ->assertDontSee('Kandelia <span class="genus-local-name">()</span>', false);

        $expert = User::factory()->create(['role' => 'expert']);
        $this->actingAs($expert)->get(route('expert.recommendations.index'))
            ->assertOk()
            ->assertSee('data-genus="Pemphis"', false)
            ->assertSee('More genera (12)');
    }
}
