<?php

namespace Tests\Feature;

use App\Models\Delineation;
use App\Models\DelineationPhoto;
use App\Models\User;
use App\Notifications\DelineationPhotosAdded;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DelineationPhotoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        if (! function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('GD is not installed.');
        }
        Storage::fake('local');
    }

    private function delineation(User $owner, array $attributes = []): Delineation
    {
        return Delineation::create(array_merge([
            'user_id' => $owner->id,
            'name' => 'Creek mangroves',
            // About 1.1 km square from (10.00, 124.00) to (10.01, 124.01), in [lat, lng].
            'features' => [[
                'type' => 'area',
                'coords' => [[10.0, 124.0], [10.0, 124.01], [10.01, 124.01], [10.01, 124.0], [10.0, 124.0]],
                'genera' => ['Rhizophora'],
            ]],
        ], $attributes));
    }

    /** A JPEG with EXIF GPS (and the time it was taken) when $lat/$lng are given. */
    private function photo(?float $lat = null, ?float $lng = null, string $taken = '2026:11:20 09:15:00'): UploadedFile
    {
        $image = imagecreatetruecolor(400, 300);
        imagefill($image, 0, 0, imagecolorallocate($image, 30, 158, 98));
        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();

        if ($lat !== null && $lng !== null) {
            $exif = 'Exif'."\0\0".$this->tiff($lat, $lng, $taken);
            $jpeg = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
        }
        $path = tempnam(sys_get_temp_dir(), 'photo').'.jpg';
        file_put_contents($path, $jpeg);

        return new UploadedFile($path, 'field.jpg', 'image/jpeg', null, true);
    }

    /** Little-endian TIFF block: IFD0 -> Exif IFD (DateTimeOriginal) and GPS IFD (lat/lng as degrees/minutes/seconds). */
    private function tiff(float $lat, float $lng, string $taken): string
    {
        $entry = fn (int $tag, int $type, int $count, string $value) => pack('vvV', $tag, $type, $count).str_pad($value, 4, "\0");
        $ifd = fn (array $entries) => pack('v', count($entries)).implode('', $entries).pack('V', 0);
        $rational = function (float $degrees): string {
            $d = (int) floor($degrees);
            $m = (int) floor(($degrees - $d) * 60);
            $s = (int) round((($degrees - $d) * 60 - $m) * 60 * 1000);

            return pack('VVVVVV', $d, 1, $m, 1, $s, 1000);
        };

        $ifd0Offset = 8;
        $ifd0Size = 2 + 2 * 12 + 4;
        $exifOffset = $ifd0Offset + $ifd0Size;
        $exifSize = 2 + 12 + 4;
        $takenOffset = $exifOffset + $exifSize;
        $gpsOffset = $takenOffset + 20;
        $gpsSize = 2 + 4 * 12 + 4;
        $latOffset = $gpsOffset + $gpsSize;
        $lngOffset = $latOffset + 24;

        return 'II'.pack('vV', 42, $ifd0Offset)
            .$ifd([
                $entry(0x8769, 4, 1, pack('V', $exifOffset)),
                $entry(0x8825, 4, 1, pack('V', $gpsOffset)),
            ])
            .$ifd([$entry(0x9003, 2, 20, pack('V', $takenOffset))])
            .$taken."\0"
            .$ifd([
                $entry(0x0001, 2, 2, $lat >= 0 ? "N\0" : "S\0"),
                $entry(0x0002, 5, 3, pack('V', $latOffset)),
                $entry(0x0003, 2, 2, $lng >= 0 ? "E\0" : "W\0"),
                $entry(0x0004, 5, 3, pack('V', $lngOffset)),
            ])
            .$rational(abs($lat))
            .$rational(abs($lng));
    }

    public function test_owner_adds_a_photo_and_its_gps_pins_it_inside_the_area(): void
    {
        $resident = User::factory()->create(['role' => 'end_user']);
        $delineation = $this->delineation($resident);

        $response = $this->actingAs($resident)
            ->post(route('delineations.photos.store', $delineation), ['photo' => $this->photo(10.005, 124.005)], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('photo.location_source', 'gps')
            ->assertJsonPath('photo.place', 'inside')
            ->assertJsonPath('photo.can_manage', true);

        $this->assertEqualsWithDelta(10.005, $response->json('photo.lat'), 0.0001);
        $this->assertEqualsWithDelta(124.005, $response->json('photo.lng'), 0.0001);
        // EXIF time is Philippine time: 09:15 in Manila is 01:15 UTC.
        $this->assertStringStartsWith('2026-11-20T01:15:00', $response->json('photo.taken_at'));

        $photo = DelineationPhoto::firstOrFail();
        Storage::disk('local')->assertExists([$photo->path, $photo->thumb_path]);
        // The stored copy is re-encoded: no EXIF (so no GPS or camera details) is served.
        $this->assertStringNotContainsString('Exif', Storage::disk('local')->get($photo->path));
    }

    public function test_a_photo_without_gps_is_kept_and_can_be_placed_on_the_map(): void
    {
        $resident = User::factory()->create(['role' => 'end_user']);
        $delineation = $this->delineation($resident);

        $id = $this->actingAs($resident)
            ->post(route('delineations.photos.store', $delineation), ['photo' => $this->photo()], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('photo.lat', null)
            ->assertJsonPath('photo.place', 'unknown')
            ->json('photo.id');

        $this->actingAs($resident)
            ->patchJson(route('delineations.photos.update', [$delineation, $id]), ['latitude' => 10.05, 'longitude' => 124.005])
            ->assertOk()
            ->assertJsonPath('photo.location_source', 'manual')
            ->assertJsonPath('photo.place', 'outside');

        // About 4.4 km north of the area's edge.
        $distance = DelineationPhoto::findOrFail($id)->placeAgainst(DelineationPhoto::ringsFromFeatures($delineation->features))['distance_m'];
        $this->assertEqualsWithDelta(4450, $distance, 100);
    }

    public function test_a_walk_photo_takes_the_phone_position_only_when_it_has_no_gps_of_its_own(): void
    {
        $resident = User::factory()->create(['role' => 'end_user']);
        $delineation = $this->delineation($resident);
        $phone = ['latitude' => 10.002, 'longitude' => 124.003];

        $this->actingAs($resident)
            ->post(route('delineations.photos.store', $delineation), ['photo' => $this->photo(), ...$phone], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('photo.location_source', 'device')
            ->assertJsonPath('photo.place', 'inside');

        $withGps = $this->actingAs($resident)
            ->post(route('delineations.photos.store', $delineation), ['photo' => $this->photo(10.005, 124.005), ...$phone], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('photo.location_source', 'gps');
        $this->assertEqualsWithDelta(10.005, $withGps->json('photo.lat'), 0.0001);
    }

    private function upload(User $user, Delineation $delineation): void
    {
        $this->actingAs($user)
            ->post(route('delineations.photos.store', $delineation), ['photo' => $this->photo()], ['Accept' => 'application/json'])
            ->assertCreated();
    }

    private function photoNotifications(User $user)
    {
        return $user->fresh()->notifications()->where('type', DelineationPhotosAdded::class)->get();
    }

    public function test_experts_get_one_notification_per_upload_batch_from_a_resident(): void
    {
        $resident = User::factory()->create(['role' => 'end_user', 'name' => 'Ana Cruz']);
        $experts = User::factory()->count(2)->create(['role' => 'expert']);
        $delineation = $this->delineation($resident);

        $this->upload($resident, $delineation);
        $this->upload($resident, $delineation);
        $this->upload($resident, $delineation);

        foreach ($experts as $expert) {
            $notifications = $this->photoNotifications($expert);
            $this->assertCount(1, $notifications, 'Three photos in a row make one notification.');
            $this->assertSame(3, $notifications->first()->data['photo_count']);
            $this->assertSame('Ana Cruz added 3 field photos to "Creek mangroves". It is waiting for review.', $notifications->first()->data['message']);
            $this->assertSame($delineation->id, $notifications->first()->data['delineation_id']);
        }

        // Once read, the next photo starts a new notification.
        $experts[0]->unreadNotifications->markAsRead();
        $this->upload($resident, $delineation);
        $this->assertCount(2, $this->photoNotifications($experts[0]));
        $this->assertSame(1, $this->photoNotifications($experts[0])->sortByDesc('created_at')->firstWhere('read_at', null)->data['photo_count']);

        // Deleting the area removes them.
        $delineation->delete();
        $this->assertCount(0, $this->photoNotifications($experts[1]));
    }

    public function test_photo_notifications_go_to_the_reviewing_expert_and_not_for_experts_own_photos(): void
    {
        $resident = User::factory()->create(['role' => 'end_user']);
        $reviewer = User::factory()->create(['role' => 'expert']);
        $other = User::factory()->create(['role' => 'expert']);

        $rejected = $this->delineation($resident, ['is_rejected' => true, 'rejected_by' => $reviewer->id, 'rejected_at' => now()]);
        $this->upload($resident, $rejected);
        $this->assertCount(1, $this->photoNotifications($reviewer));
        $this->assertCount(0, $this->photoNotifications($other));

        // An expert's own photos on a resident's area notify nobody.
        $pending = $this->delineation($resident, ['name' => 'Pending area']);
        $this->upload($other, $pending);
        $this->assertCount(1, $this->photoNotifications($reviewer));
        $this->assertCount(0, $this->photoNotifications($other));
    }

    public function test_who_can_see_add_and_delete_photos(): void
    {
        $owner = User::factory()->create(['role' => 'end_user']);
        $neighbour = User::factory()->create(['role' => 'end_user']);
        $expert = User::factory()->create(['role' => 'expert']);
        $admin = User::factory()->create(['role' => 'admin']);
        $pending = $this->delineation($owner);

        // Pending: only the owner, experts and admins see it; other residents get a 404.
        $this->actingAs($neighbour)->getJson(route('delineations.photos.index', $pending))->assertNotFound();
        $this->actingAs($neighbour)
            ->post(route('delineations.photos.store', $pending), ['photo' => $this->photo()], ['Accept' => 'application/json'])
            ->assertNotFound();
        $this->actingAs($admin)->getJson(route('delineations.photos.index', $pending))->assertOk()->assertJsonPath('can_add', false);
        $this->actingAs($admin)
            ->post(route('delineations.photos.store', $pending), ['photo' => $this->photo()], ['Accept' => 'application/json'])
            ->assertForbidden();

        $id = $this->actingAs($expert)
            ->post(route('delineations.photos.store', $pending), ['photo' => $this->photo()], ['Accept' => 'application/json'])
            ->assertCreated()
            ->json('photo.id');
        $this->actingAs($owner)->get(route('delineations.photos.image', [$pending, $id]))->assertOk();

        // Approved: everyone sees the photos, but only the owner and experts manage them.
        $pending->update(['is_approved' => true]);
        $this->actingAs($neighbour)->getJson(route('delineations.photos.index', $pending))
            ->assertOk()
            ->assertJsonPath('can_add', false)
            ->assertJsonPath('photos.0.can_manage', false);
        $this->actingAs($neighbour)->get(route('delineations.photos.image', [$pending, $id]).'?size=thumb')->assertOk();
        $this->actingAs($neighbour)->deleteJson(route('delineations.photos.destroy', [$pending, $id]))->assertForbidden();

        $this->actingAs($owner)->deleteJson(route('delineations.photos.destroy', [$pending, $id]))->assertOk();
        $this->assertDatabaseCount('delineation_photos', 0);
    }

    public function test_a_photo_of_another_area_is_not_reachable_through_this_one(): void
    {
        $owner = User::factory()->create(['role' => 'end_user']);
        $first = $this->delineation($owner);
        $second = $this->delineation($owner, ['name' => 'Second']);
        $id = $this->actingAs($owner)
            ->post(route('delineations.photos.store', $first), ['photo' => $this->photo()], ['Accept' => 'application/json'])
            ->json('photo.id');

        $this->actingAs($owner)->get(route('delineations.photos.image', [$second, $id]))->assertNotFound();
        $this->actingAs($owner)->deleteJson(route('delineations.photos.destroy', [$second, $id]))->assertNotFound();
    }

    public function test_deleting_the_delineation_removes_its_photo_files(): void
    {
        $owner = User::factory()->create(['role' => 'end_user']);
        $delineation = $this->delineation($owner);
        $this->actingAs($owner)
            ->post(route('delineations.photos.store', $delineation), ['photo' => $this->photo(10.005, 124.005)], ['Accept' => 'application/json'])
            ->assertCreated();
        $photo = DelineationPhoto::firstOrFail();

        $delineation->delete();

        Storage::disk('local')->assertMissing([$photo->path, $photo->thumb_path]);
        $this->assertDatabaseCount('delineation_photos', 0);
    }

    public function test_an_area_holds_a_limited_number_of_photos_and_rejects_non_images(): void
    {
        $owner = User::factory()->create(['role' => 'end_user']);
        $delineation = $this->delineation($owner);

        $this->actingAs($owner)
            ->post(route('delineations.photos.store', $delineation), ['photo' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('photo');

        foreach (range(1, DelineationPhoto::MAX_PER_DELINEATION) as $i) {
            $delineation->photos()->create([
                'user_id' => $owner->id, 'path' => "x/{$i}.jpg", 'thumb_path' => "x/{$i}_t.jpg", 'width' => 1, 'height' => 1,
            ]);
        }
        $this->actingAs($owner)
            ->post(route('delineations.photos.store', $delineation), ['photo' => $this->photo()], ['Accept' => 'application/json'])
            ->assertUnprocessable();
    }
}
