<?php

namespace App\Http\Controllers;

use App\Models\Delineation;
use App\Models\DelineationPhoto;
use App\Models\User;
use App\Models\UserActivity;
use App\Notifications\DelineationPhotosAdded;
use App\Services\FieldPhotoProcessor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Geotagged field photos of a delineation (map details panel, "Field photos").
 * Seen by whoever can see the area (its owner, experts and admins; everyone once it is approved);
 * added by its owner and experts; changed or deleted by the uploader, the owner and experts.
 */
class DelineationPhotoController extends Controller
{
    public function index(Request $request, Delineation $delineation): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->canView($user, $delineation), 404);

        return response()->json($this->payload($user, $delineation));
    }

    /** One photo per request (the page sends them one after another), so a big phone photo fits the upload limit. */
    public function store(Request $request, Delineation $delineation, FieldPhotoProcessor $processor): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->canView($user, $delineation), 404);
        abort_unless($this->canAdd($user, $delineation), 403);

        $validated = $request->validate([
            'photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.DelineationPhoto::MAX_UPLOAD_KB],
            'caption' => ['nullable', 'string', 'max:500'],
            // The device's position when the photo was taken (Walk the boundary): used when the photo has no GPS.
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
        ], [
            'photo.image' => 'Only pictures can be added (JPG, PNG or WebP).',
            'photo.mimes' => 'Only JPG, PNG or WebP pictures can be added.',
            'photo.max' => 'The photo is larger than '.(DelineationPhoto::MAX_UPLOAD_KB / 1024).' MB.',
        ]);

        if ($delineation->photos()->count() >= DelineationPhoto::MAX_PER_DELINEATION) {
            return response()->json([
                'message' => 'This area already has '.DelineationPhoto::MAX_PER_DELINEATION.' photos. Delete one to add another.',
            ], 422);
        }

        try {
            $stored = $processor->store($request->file('photo'), $delineation->id);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        $source = $stored['latitude'] !== null ? DelineationPhoto::SOURCE_GPS : null;
        if ($source === null && isset($validated['latitude'], $validated['longitude'])) {
            $stored['latitude'] = round((float) $validated['latitude'], 7);
            $stored['longitude'] = round((float) $validated['longitude'], 7);
            $source = DelineationPhoto::SOURCE_DEVICE;
        }

        $photo = $delineation->photos()->create([
            ...$stored,
            'user_id' => $user->id,
            'location_source' => $source,
            'caption' => $this->cleanCaption($validated['caption'] ?? null),
        ]);
        $photo->setRelation('user', $user);
        $photo->setRelation('delineation', $delineation);

        UserActivity::record($user, 'Added a field photo to: '.$delineation->name, 'Map Delineation', 'secondary', $delineation);
        DelineationPhotosAdded::notifyExperts($delineation, $user);

        return response()->json([
            'photo' => $this->photoPayload($user, $photo, DelineationPhoto::ringsFromFeatures($delineation->features)),
        ], 201);
    }

    /** Caption, or the location: placed on the map by hand (or cleared). */
    public function update(Request $request, Delineation $delineation, DelineationPhoto $photo): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->canView($user, $delineation), 404);
        $photo->setRelation('delineation', $delineation);
        abort_unless($photo->canBeManagedBy($user), 403);

        $validated = $request->validate([
            'caption' => ['sometimes', 'nullable', 'string', 'max:500'],
            'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
        ]);

        if (array_key_exists('caption', $validated)) {
            $photo->caption = $this->cleanCaption($validated['caption']);
        }
        if (array_key_exists('latitude', $validated) || array_key_exists('longitude', $validated)) {
            $hasPoint = ($validated['latitude'] ?? null) !== null && ($validated['longitude'] ?? null) !== null;
            $photo->latitude = $hasPoint ? round((float) $validated['latitude'], 7) : null;
            $photo->longitude = $hasPoint ? round((float) $validated['longitude'], 7) : null;
            $photo->location_source = $hasPoint ? DelineationPhoto::SOURCE_MANUAL : null;
        }
        $photo->save();
        $photo->loadMissing('user:id,name');

        return response()->json([
            'photo' => $this->photoPayload($user, $photo, DelineationPhoto::ringsFromFeatures($delineation->features)),
        ]);
    }

    public function destroy(Request $request, Delineation $delineation, DelineationPhoto $photo): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->canView($user, $delineation), 404);
        $photo->setRelation('delineation', $delineation);
        abort_unless($photo->canBeManagedBy($user), 403);

        $photo->delete();
        UserActivity::record($user, 'Deleted a field photo of: '.$delineation->name, 'Map Delineation', 'secondary', $delineation);

        return response()->json(['message' => 'Photo deleted.']);
    }

    /** The stored picture (size=thumb for the thumbnail), private to those who can see the area. */
    public function image(Request $request, Delineation $delineation, DelineationPhoto $photo): Response
    {
        abort_unless($this->canView($request->user(), $delineation), 404);
        $path = $request->query('size') === 'thumb' ? $photo->thumb_path : $photo->path;
        $disk = Storage::disk('local');
        abort_unless($path && $disk->exists($path), 404);

        return $disk->response($path, null, [
            'Content-Type' => 'image/jpeg',
            // Private: the browser may keep it, shared caches (Cloudflare) may not.
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    private function canView(?User $user, Delineation $delineation): bool
    {
        return $user !== null && (
            $user->isExpert()
            || $user->isAdmin()
            || $delineation->user_id === $user->id
            || ($delineation->is_approved && ! $delineation->is_rejected)
        );
    }

    /** The area's owner and experts add photos (admins only clean up, so they don't). */
    private function canAdd(User $user, Delineation $delineation): bool
    {
        return $user->isExpert() || ($delineation->user_id === $user->id && ! $user->isAdmin());
    }

    private function payload(User $user, Delineation $delineation): array
    {
        $rings = DelineationPhoto::ringsFromFeatures($delineation->features);
        $photos = $delineation->photos()->with('user:id,name')->get();
        $photos->each->setRelation('delineation', $delineation);

        return [
            'photos' => $photos->map(fn (DelineationPhoto $photo) => $this->photoPayload($user, $photo, $rings))->values(),
            'can_add' => $this->canAdd($user, $delineation),
            'max' => DelineationPhoto::MAX_PER_DELINEATION,
        ];
    }

    private function photoPayload(User $user, DelineationPhoto $photo, array $rings): array
    {
        $place = $photo->placeAgainst($rings);
        $version = $photo->updated_at?->timestamp ?? 0;
        $imageUrl = route('delineations.photos.image', ['delineation' => $photo->delineation_id, 'photo' => $photo->id]);

        return [
            'id' => $photo->id,
            'url' => $imageUrl.'?v='.$version,
            'thumb_url' => $imageUrl.'?size=thumb&v='.$version,
            'width' => $photo->width,
            'height' => $photo->height,
            'caption' => $photo->caption,
            'lat' => $photo->latitude,
            'lng' => $photo->longitude,
            'location_source' => $photo->location_source,
            'place' => $place['status'],
            'distance_m' => $place['distance_m'],
            'taken_at' => $photo->taken_at?->toIso8601String(),
            'created_at' => $photo->created_at?->toIso8601String(),
            'uploaded_by' => $photo->user?->name ?? 'Former user',
            'can_manage' => $photo->canBeManagedBy($user),
        ];
    }

    private function cleanCaption(?string $caption): ?string
    {
        $caption = trim((string) $caption);

        return $caption === '' ? null : $caption;
    }
}
