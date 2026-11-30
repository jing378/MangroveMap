<?php

namespace App\Http\Controllers;

use App\Exceptions\ProcessingStopped;
use App\Jobs\ClassifyDroneImagery;
use App\Jobs\FinalizeDroneImagery;
use App\Jobs\ProcessDroneImagery;
use App\Jobs\SegmentDroneImagery;
use App\Models\Delineation;
use App\Models\DroneImageryLayer;
use App\Models\User;
use App\Notifications\DelineationWithdrawn;
use App\Services\BoundaryResolver;
use App\Services\DelineationReassessment;
use App\Services\DroneImageryDelineationPublisher;
use App\Services\MangroveSegmentationService;
use App\Support\ProcessingStop;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class DroneImageryController extends Controller
{
    /**
     * Fully transparent 1x1 RGBA PNG served for empty tiles inside a layer's bounds
     * (gdal2tiles --exclude skips them). Must have alpha 0, or Leaflet paints solid squares.
     */
    public const TRANSPARENT_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGNgYGBgAAAABQABpfZFQAAAAABJRU5ErkJggg==';

    /** Review editor limits: masking polygons per layer, their total vertices, and the position nudge. */
    public const MAX_EDIT_POLYGONS = 100;

    public const MAX_EDIT_VERTICES = 20000;

    public const MAX_OFFSET_METRES = 50;

    /** Approved imagery (its delineation was approved) opens view-only and refuses edits. */
    public const APPROVED_VIEW_ONLY_MESSAGE = 'This imagery was approved by an expert and is view-only now. Its delineation can still be changed on the map.';

    public function index(Request $request): JsonResponse
    {
        $viewer = $request->user();
        $this->publishStrandedSubmissions($viewer);
        $layers = $this->visibleLayersQuery($viewer)
            ->whereDoesntHave('hiddenByUsers', fn (Builder $query) => $query->whereKey($viewer->id))
            ->with(['user:id,name,role', 'delineation:id,drone_imagery_layer_id,is_approved,is_rejected,rejection_notes'])
            ->withExists('photoFiles')
            ->latest()
            ->get();

        return response()->json([
            'layers' => $layers->map(fn (DroneImageryLayer $layer) => [
                'id' => $layer->id,
                'name' => $layer->name,
                'uploaded_by' => $layer->user?->name,
                'uploader_role' => $layer->user?->role,
                'is_owner' => (int) $layer->user_id === (int) $viewer->id,
                'status' => $layer->status,
                'source_type' => $layer->source_type,
                // "photos": made from drone photos placed one by one (DronePhotoGeoreferencer), else GeoTIFFs.
                'source_format' => $layer->sourceFormat(),
                'bounds' => $layer->status === 'ready' ? $layer->bounds : null,
                'zoom_min' => $layer->zoom_min,
                'zoom_max' => $layer->zoom_max,
                'tile_url' => $layer->status === 'ready'
                    ? url("/drone-imagery/{$layer->id}/tiles/{z}/{x}/{y}")
                    : null,
                'display_opacity' => $layer->display_opacity,
                'processed_at' => $layer->processed_at?->toIso8601String(),
                'created_at' => $layer->created_at?->toIso8601String(),
                'error_message' => $layer->error_message,
                ...$this->reviewPayload($layer, $viewer),
                ...$this->segmentationPayload($layer),
            ]),
        ]);
    }

    /**
     * FinalizeDroneImagery creates the delineation once the imagery is tiled. If that did not happen (e.g. a
     * long-running drone worker still had the code from before it was added, or the step failed), a confirmed
     * submission would sit at "Not submitted". Create it here, when the owner's uploads are loaded (the Drone
     * Upload page polls this). Only details from a real confirm (submitted_at), never a saved draft.
     */
    private function publishStrandedSubmissions(User $viewer): void
    {
        DroneImageryLayer::query()
            ->where('user_id', $viewer->id)
            ->where('status', 'ready')
            ->whereNotNull('delineation_details')
            ->whereDoesntHave('delineation')
            ->get()
            ->filter(fn (DroneImageryLayer $layer) => ! empty($layer->delineation_details['submitted_at']))
            ->each(function (DroneImageryLayer $layer) {
                try {
                    app(DroneImageryDelineationPublisher::class)->publish($layer);
                } catch (Throwable $exception) {
                    Log::error('Unable to create the delineation from drone imagery.', [
                        'layer_id' => $layer->id,
                        'exception' => $exception,
                    ]);
                }
            });
    }

    private function reviewPayload(DroneImageryLayer $layer, User $viewer): array
    {
        $isOwner = (int) $layer->user_id === (int) $viewer->id;
        $reviewState = $layer->reviewState();
        $isPublished = $layer->isPublished();

        $busy = $layer->isProcessing() || $layer->isRunningAi();

        return [
            // "Stop processing" (stopProcessing): the owner's, while a job is queued or running on this layer.
            'stop_url' => $isOwner && $busy ? route('drone-imagery.stop', $layer->id) : null,
            'stopping' => $isOwner && $busy && ProcessingStop::requested(ProcessingStop::droneKey($layer->id)),
            'review_url' => $isOwner && $layer->isReviewable() ? route('drone-imagery.edit', $layer->id) : null,
            'has_pending_edits' => $isOwner && $layer->hasPendingEdits(),
            // Expert review of the delineation submitted from this imagery (null = none submitted yet).
            'review_state' => $reviewState,
            'is_published' => $isPublished,
            'rejection_notes' => ($isOwner || $viewer->isExpert()) && $reviewState === 'rejected' ? $layer->delineation?->rejection_notes : null,
            // On the Delineate page: the owner revises it there; experts open it to review it.
            'delineation_url' => ($isOwner || $viewer->isExpert()) && $layer->delineation
                ? $layer->delineation->delineateUrlFor($viewer, false)
                : null,
            // Shown on the map without ticking it: published imagery (next to its approved delineation), and
            // for experts, resident imagery whose delineation waits for their review.
            'auto_show' => $isPublished || ($viewer->isExpert() && $layer->status === 'ready' && $reviewState === 'pending'),
        ];
    }

    /**
     * The two AI steps: the delineation (segmentation_*, SegmentDroneImagery) and the genus classification
     * (classification_*, ClassifyDroneImagery). segmentation_stats also carries the classification's
     * genus_suggestion / canopy_count / canopies_by_genus (DroneImageryLayer::aiStats).
     */
    private function segmentationPayload(DroneImageryLayer $layer): array
    {
        $segmented = $layer->segmentation_status === 'ready';
        $stats = $segmented ? $layer->aiStats() : null;

        return [
            'segmentation_status' => $layer->segmentation_status,
            'segmentation_stats' => $stats,
            'segmentation_error' => $layer->segmentation_status === 'failed' ? $layer->segmentation_error : null,
            'segmented_at' => $layer->segmented_at?->toIso8601String(),
            'segmentation_url' => $segmented
                ? route('drone-imagery.segmentation.show', $layer->id)
                : null,
            // Genus classification: null = not run (or no genus model), queued | processing | ready | failed.
            'classification_status' => $segmented ? $layer->classification_status : null,
            'classification_error' => $segmented && $layer->classification_status === 'failed' ? $layer->classification_error : null,
            'classified_at' => $segmented ? $layer->classified_at?->toIso8601String() : null,
            // Every canopy the classification pinpointed (null when it has not run).
            'canopies_url' => $segmented && $layer->classification_status === 'ready' && ($stats['canopy_count'] ?? null) !== null
                ? route('drone-imagery.canopies.show', $layer->id)
                : null,
        ];
    }

    /** AI-detected mangrove extent as delineation-ready area features. */
    public function segmentation(Request $request, int $layerId): JsonResponse
    {
        $layer = $this->segmentedLayer($request, $layerId);

        $disk = Storage::disk('local');
        if ($layer->segmentation_path !== "drone-imagery/processed/{$layer->id}/ai_extent.json"
            || ! $disk->exists($layer->segmentation_path)) {
            abort(404);
        }

        $result = json_decode((string) $disk->get($layer->segmentation_path), true);

        return response()->json([
            'id' => $layer->id,
            'name' => $layer->name,
            'features' => $result['features'] ?? [],
            'stats' => $layer->aiStats(is_array($result['stats'] ?? null) ? $result['stats'] : null),
            'segmented_at' => $layer->segmented_at?->toIso8601String(),
        ]);
    }

    /**
     * Every canopy the genus classification pinpointed on this imagery (genus, confidence, ground area, centre
     * and outline in [lat, lng]), from its last run. Same visibility as the extent. The owner's area
     * corrections do not change them: they are what the model saw.
     */
    public function canopies(Request $request, int $layerId): JsonResponse
    {
        $layer = $this->segmentedLayer($request, $layerId);

        $disk = Storage::disk('local');
        if (! $disk->exists($layer->canopiesPath())) {
            abort(404);
        }

        $result = json_decode((string) $disk->get($layer->canopiesPath()), true);
        if (! is_array($result)) {
            abort(404);
        }

        return response()->json([
            'id' => $layer->id,
            'name' => $layer->name,
            'count' => (int) ($result['count'] ?? 0),
            'kept' => (int) ($result['kept'] ?? 0),
            'by_genus' => (array) ($result['by_genus'] ?? []),
            'canopies' => array_values((array) ($result['canopies'] ?? [])),
            // Position nudge the canopies were placed at, for the review editor.
            'offset' => $this->canopiesOffset($layer),
            'segmented_at' => $layer->segmented_at?->toIso8601String(),
            'classified_at' => $layer->classified_at?->toIso8601String(),
        ]);
    }

    /** Offset contained in the canopy coordinates: the raster's at classification (older runs: the extent's). */
    private function canopiesOffset(DroneImageryLayer $layer): array
    {
        return $layer->classification_stats['offset']
            ?? $layer->segmentation_stats['offset']
            ?? DroneImageryLayer::EMPTY_EDITS['offset'];
    }

    /**
     * The owner's canopy corrections (review editor): Save draft / Confirm sends the centres of the pins the
     * owner removed, like the mangrove area corrections. A centre that matches no canopy (already removed)
     * is ignored. The counts in canopies.json and classification_stats follow. The genus suggestion is
     * unchanged: it is counted from the genus map, not from the pins.
     */
    public function updateCanopies(Request $request, int $layerId): JsonResponse
    {
        $layer = $this->reviewableLayer($request, $layerId);
        if ($layer instanceof JsonResponse) {
            return $layer;
        }

        if ($layer->isRunningAi() || $layer->segmentation_status !== 'ready' || $layer->classification_status !== 'ready') {
            return response()->json([
                'message' => 'Wait until AI detection finishes before removing canopies.',
            ], 409);
        }

        $max = max(1, (int) config('ml.genus.canopy_max', 3000));
        $validated = $request->validate([
            // Whole canopies, by centre (pins without an outline, or every patch at once).
            'removed' => ['present', 'array', 'max:'.$max],
            'removed.*' => ['array', 'size:2'],
            'removed.*.0' => ['required', 'numeric', 'between:-90,90'],
            'removed.*.1' => ['required', 'numeric', 'between:-180,180'],
            // Single patches of a canopy, by the first point of their outline.
            'removed_rings' => ['sometimes', 'array', 'max:'.($max * 20)],
            'removed_rings.*' => ['array', 'size:2'],
            'removed_rings.*.0' => ['required', 'numeric', 'between:-90,90'],
            'removed_rings.*.1' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $disk = Storage::disk('local');
        $result = $disk->exists($layer->canopiesPath())
            ? json_decode((string) $disk->get($layer->canopiesPath()), true)
            : null;
        if (! is_array($result)) {
            abort(404);
        }

        // Points are matched as stored (7 decimals, like the editor's keys), so an exact key is enough.
        $key = fn ($point): string => sprintf('%.7f,%.7f', (float) $point[0], (float) $point[1]);
        $removed = array_flip(array_map($key, $validated['removed']));
        $removedRings = array_flip(array_map($key, $validated['removed_rings'] ?? []));

        $canopies = [];
        $byGenus = array_map('intval', (array) ($result['by_genus'] ?? []));
        $removedCount = 0;
        foreach ((array) ($result['canopies'] ?? []) as $canopy) {
            $center = is_array($canopy) ? ($canopy['center'] ?? null) : null;
            $gone = is_array($center) && count($center) >= 2 && isset($removed[$key($center)]);
            if (! $gone && $removedRings !== []) {
                [$canopy, $gone] = $this->withoutRemovedRings($canopy, $removedRings, $key);
            }
            if ($gone) {
                $removedCount++;
                $genus = (string) ($canopy['genus'] ?? '');
                if ($genus !== '' && ($byGenus[$genus] ?? 0) > 0) {
                    $byGenus[$genus]--;
                }

                continue;
            }
            $canopies[] = $canopy;
        }

        $result['canopies'] = $canopies;
        $result['count'] = max(count($canopies), (int) ($result['count'] ?? 0) - $removedCount);
        $result['kept'] = count($canopies);
        $result['by_genus'] = $byGenus;
        $disk->put($layer->canopiesPath(), json_encode($result, JSON_UNESCAPED_SLASHES));

        $layer->update(['classification_stats' => [
            ...($layer->classification_stats ?? []),
            'canopy_count' => $result['count'],
            'canopies_by_genus' => $byGenus,
        ]]);

        return response()->json([
            'id' => $layer->id,
            'count' => $result['count'],
            'kept' => $result['kept'],
            'by_genus' => $byGenus,
            'canopies' => $canopies,
            'offset' => $this->canopiesOffset($layer),
            'segmented_at' => $layer->segmented_at?->toIso8601String(),
            'stats' => $layer->aiStats(),
        ]);
    }

    /**
     * A canopy without the patches the owner removed. Its area shrinks by the removed share and its centre
     * moves to the largest patch left. Returns [canopy, true] when no patch is left (the canopy is gone).
     *
     * @param  array<string, int>  $removedRings  keys of the first point of each removed ring
     * @return array{0: mixed, 1: bool}
     */
    private function withoutRemovedRings(mixed $canopy, array $removedRings, \Closure $key): array
    {
        if (! is_array($canopy)) {
            return [$canopy, false];
        }
        $rings = is_array($canopy['rings'] ?? null) ? $canopy['rings'] : (is_array($canopy['coords'] ?? null) ? [$canopy['coords']] : []);
        $rings = array_values(array_filter($rings, fn ($ring) => is_array($ring) && count($ring) >= 3));
        if ($rings === []) {
            return [$canopy, false];
        }

        $kept = array_values(array_filter($rings, fn (array $ring) => ! isset($removedRings[$key($ring[0])])));
        if (count($kept) === count($rings)) {
            return [$canopy, false];
        }
        if ($kept === []) {
            return [$canopy, true];
        }

        // Shoelace in degrees: only the ratio between patches is used, so the units cancel out.
        $area = fn (array $ring): float => abs(array_sum(array_map(
            fn (array $point, int $index) => (float) $point[1] * (float) $ring[($index + 1) % count($ring)][0]
                - (float) $ring[($index + 1) % count($ring)][1] * (float) $point[0],
            $ring,
            array_keys($ring),
        ))) / 2;
        $total = array_sum(array_map($area, $rings));
        $left = array_map($area, $kept);
        if (isset($canopy['area_m2']) && $total > 0) {
            $canopy['area_m2'] = round((float) $canopy['area_m2'] * array_sum($left) / $total, 2);
        }
        $largest = $kept[array_search(max($left), $left, true)];
        $canopy['center'] = [
            round(array_sum(array_map(fn ($point) => (float) $point[0], $largest)) / count($largest), 7),
            round(array_sum(array_map(fn ($point) => (float) $point[1], $largest)) / count($largest), 7),
        ];
        $canopy['rings'] = $kept;
        $canopy['coords'] = $largest;

        return [$canopy, false];
    }

    /** A layer whose AI result the viewer may see: visible to them, not hidden, and segmented. */
    private function segmentedLayer(Request $request, int $layerId): DroneImageryLayer
    {
        $viewer = $request->user();

        // awaiting_review layers only match for their owner (shared layers must be ready), for the review editor.
        return $this->visibleLayersQuery($viewer)
            ->whereIn('status', ['ready', 'awaiting_review'])
            ->where('segmentation_status', 'ready')
            ->whereDoesntHave('hiddenByUsers', fn (Builder $query) => $query->whereKey($viewer->id))
            ->findOrFail($layerId);
    }

    /** Queue (or re-run) AI segmentation for a ready or under-review layer the viewer owns. */
    public function segment(Request $request, int $layerId): JsonResponse
    {
        $layer = DroneImageryLayer::query()
            ->where('user_id', $request->user()->id)
            ->findOrFail($layerId);

        if (! in_array($layer->status, ['ready', 'awaiting_review'], true)) {
            return response()->json([
                'message' => 'Wait until the imagery has finished processing before running AI segmentation.',
            ], 409);
        }

        if ($layer->isApproved()) {
            return response()->json(['message' => self::APPROVED_VIEW_ONLY_MESSAGE], 409);
        }

        if ($layer->isSegmenting()) {
            return response()->json([
                'message' => 'AI segmentation is already running for this layer.',
            ], 409);
        }

        $layer->update(['segmentation_status' => 'queued', 'segmentation_error' => null]);

        try {
            SegmentDroneImagery::dispatch($layer->id);
        } catch (Throwable $exception) {
            $layer->update([
                'segmentation_status' => 'failed',
                'segmentation_error' => 'Unable to queue AI segmentation. Please try again later.',
            ]);
            Log::error('Unable to queue drone imagery segmentation.', [
                'layer_id' => $layer->id,
                'exception' => $exception,
            ]);

            return response()->json([
                'message' => 'AI segmentation could not be queued.',
            ], 503);
        }

        return response()->json([
            'id' => $layer->id,
            'segmentation_status' => 'queued',
        ], 202);
    }

    /**
     * Queue (or re-run) only the genus classification for the owner's layer: the mangrove areas, AI-drawn or
     * corrected, stay as they are and the genus is counted inside them (ClassifyDroneImagery).
     */
    public function classify(Request $request, int $layerId, MangroveSegmentationService $segmentation): JsonResponse
    {
        $layer = DroneImageryLayer::query()
            ->where('user_id', $request->user()->id)
            ->findOrFail($layerId);

        if (! in_array($layer->status, ['ready', 'awaiting_review'], true)) {
            return response()->json([
                'message' => 'Wait until the imagery has finished processing before detecting the genus.',
            ], 409);
        }

        if ($layer->isApproved()) {
            return response()->json(['message' => self::APPROVED_VIEW_ONLY_MESSAGE], 409);
        }

        if ($layer->isRunningAi()) {
            return response()->json([
                'message' => 'Wait until AI detection finishes.',
            ], 409);
        }

        if ($layer->segmentation_status !== 'ready') {
            return response()->json([
                'message' => 'Detect or draw the mangrove areas before detecting the genus.',
            ], 409);
        }

        if (! $segmentation->genusAvailable()) {
            return response()->json([
                'message' => 'No genus model is installed. An admin can upload one on the AI Models page.',
            ], 409);
        }

        if (! ClassifyDroneImagery::queueFor($layer)) {
            return response()->json([
                'message' => 'Genus detection could not be queued.',
            ], 503);
        }

        return response()->json([
            'id' => $layer->id,
            'classification_status' => 'queued',
        ], 202);
    }

    private function visibleLayersQuery(User $viewer): Builder
    {
        return DroneImageryLayer::query()
            ->where(function ($query) use ($viewer) {
                // Admins manage every layer (Map Layers page); experts oversee every upload (residents' and
                // other experts', listed on Drone Upload with the uploader's name), so both see all of them.
                // What goes on the map is still decided by auto_show (published, or awaiting their review).
                if ($viewer->isAdmin() || $viewer->isExpert()) {
                    return;
                }

                // Residents: their own layers in any state, plus published ones (an expert's, or a
                // resident's whose delineation an expert approved).
                $query->where('user_id', $viewer->id)
                    ->orWhere(fn (Builder $published) => $published->published());
            });
    }

    /**
     * GeoTIFFs per batch (DRONE_MAX_UPLOAD_FILES). The Drone Upload page sends each file in chunks of its own
     * requests, so PHP's max_file_uploads does not cap it; only the one-request store() is (maxSingleRequestFiles).
     */
    public static function maxUploadFiles(): int
    {
        return max(1, (int) config('gdal.max_upload_files', 100));
    }

    /** store() posts every file in one request, so PHP's max_file_uploads caps it too. */
    public static function maxSingleRequestFiles(): int
    {
        $phpLimit = (int) ini_get('max_file_uploads');

        return $phpLimit > 0 ? min(self::maxUploadFiles(), $phpLimit) : self::maxUploadFiles();
    }

    /** Drone photos (JPG/PNG) per upload. Chunked uploads only, so PHP's max_file_uploads does not cap it. */
    public static function maxUploadPhotos(): int
    {
        return max(1, (int) config('gdal.max_upload_photos', 500));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:120'],
            'files' => ['required', 'array', 'min:1', 'max:'.self::maxSingleRequestFiles()],
            'files.*' => ['required', 'file', 'extensions:tif,tiff', 'max:1048576'],
        ]);

        $files = $request->file('files');
        $disk = Storage::disk('local');
        $storedPaths = [];

        try {
            $layer = DB::transaction(function () use ($request, $validated, $files, &$storedPaths) {
                $layer = DroneImageryLayer::create([
                    'user_id' => $request->user()->id,
                    'name' => $validated['name'] ?? 'Drone imagery',
                    'status' => 'queued',
                    'source_type' => count($files) > 1 ? 'batch' : 'single',
                ]);

                foreach ($files as $index => $file) {
                    $directory = "drone-imagery/uploads/{$layer->id}";
                    $storedPath = $file->store($directory, 'local');
                    if ($storedPath === false) {
                        throw new RuntimeException('Unable to save an uploaded TIFF file.');
                    }

                    $storedPaths[] = $storedPath;
                    $layer->files()->create([
                        'original_name' => Str::limit($file->getClientOriginalName(), 255, ''),
                        'stored_path' => $storedPath,
                        'mime_type' => $file->getMimeType(),
                        'file_size' => $file->getSize(),
                        'sort_order' => $index,
                    ]);
                }

                return $layer;
            });
        } catch (Throwable $exception) {
            $disk->delete($storedPaths);
            throw $exception;
        }

        return self::queueProcessing($layer, count($files));
    }

    /** Queues the uploaded layer for GDAL processing and returns the upload's JSON reply (also used by chunked uploads). */
    public static function queueProcessing(DroneImageryLayer $layer, int $fileCount): JsonResponse
    {
        try {
            ProcessDroneImagery::dispatch($layer->id);
        } catch (Throwable $exception) {
            $layer->update([
                'status' => 'failed',
                'error_message' => 'Unable to queue raster processing. Please try again later.',
            ]);
            Log::error('Unable to queue drone imagery processing.', [
                'layer_id' => $layer->id,
                'exception' => $exception,
            ]);

            return response()->json([
                'message' => 'The TIFF files were uploaded but could not be queued for processing.',
                'id' => $layer->id,
                'status' => 'failed',
            ], 503);
        }

        return response()->json([
            'id' => $layer->id,
            'name' => $layer->name,
            'status' => $layer->status,
            'source_type' => $layer->source_type,
            'file_count' => $fileCount,
        ], 202);
    }

    public function show(Request $request, int $layerId): JsonResponse
    {
        $layer = DroneImageryLayer::query()
            ->where('user_id', $request->user()->id)
            ->with('files:id,drone_imagery_layer_id,original_name,file_size,sort_order')
            ->findOrFail($layerId);

        return response()->json([
            'id' => $layer->id,
            'name' => $layer->name,
            'status' => $layer->status,
            'source_type' => $layer->source_type,
            'files' => $layer->files->map(fn ($file) => [
                'name' => $file->original_name,
                'size' => $file->file_size,
            ]),
            'error_message' => $layer->error_message,
            ...$this->reviewPayload($layer, $request->user()),
            ...$this->segmentationPayload($layer),
        ]);
    }

    /** Drone Upload tab: upload GeoTIFFs and follow/manage the viewer's own imagery (data comes from index()). */
    public function page(Request $request): View
    {
        $viewer = $request->user();
        DroneImageryLayer::query()
            ->where('user_id', $viewer->id)
            ->where('status', 'awaiting_review')
            ->whereNull('segmentation_status')
            ->get()
            ->each(fn (DroneImageryLayer $layer) => $this->queueMissingSegmentation($layer));

        return view('users.drone-upload', [
            'page' => [
                'index_url' => route('drone-imagery.index'),
                'upload_url' => route('drone-imagery.store'),
                'uploads_url' => url('/drone-imagery/uploads'),
                'upload_parallel' => max(1, min(8, (int) config('gdal.upload_parallel', 4))),
                // Files of one batch farther apart than this are blocked before upload (and by ProcessDroneImagery).
                'batch_max_gap_m' => (float) config('gdal.batch_max_gap_m', 1000),
                'layer_url' => url('/drone-imagery'),
                // Residents' imagery reaches the map only once an expert approves its delineation.
                'needs_expert_review' => ! $viewer->isExpert(),
                // Experts also get a list of everyone else's uploads (residents and other experts).
                'shows_others' => $viewer->isExpert(),
                'max_files' => self::maxUploadFiles(),
                'max_photos' => self::maxUploadPhotos(),
                // Per file (the chunked upload's limit), checked before anything is sent.
                'max_file_bytes' => DroneImageryUploadController::MAX_FILE_BYTES,
                'highlight_id' => $request->integer('layer') ?: null,
            ],
        ]);
    }

    /** Review editor: preview the prepared mosaic over the base map, mask out non-mangrove areas, adjust and confirm. */
    public function edit(Request $request, int $layerId): View|RedirectResponse
    {
        $viewer = $request->user();
        $layer = DroneImageryLayer::query()
            ->where('user_id', $viewer->id)
            ->findOrFail($layerId);

        if (! $layer->isReviewable()) {
            return redirect()->route('drone-imagery.page', ['layer' => $layer->id]);
        }

        $this->queueMissingSegmentation($layer);

        return view('users.drone-imagery-editor', [
            'layer' => $layer,
            'editor' => [
                'id' => $layer->id,
                'name' => $layer->name,
                'status' => $layer->status,
                'error_message' => $layer->status === 'failed' ? $layer->error_message : null,
                'preview_url' => route('drone-imagery.preview', $layer->id),
                'preview_bounds' => $layer->preview_bounds,
                'edits' => $layer->currentEdits(),
                'opacity' => $layer->display_opacity,
                'has_pending_edits' => $layer->hasPendingEdits(),
                ...$this->segmentationPayload($layer),
                'status_url' => route('drone-imagery.show', $layer->id),
                'segmentation_update_url' => route('drone-imagery.segmentation.update', $layer->id),
                'genus_preview_url' => route('drone-imagery.segmentation.genus-preview', $layer->id),
                'segment_url' => route('drone-imagery.segmentation.store', $layer->id),
                // Re-run only the genus classification (the areas stay); null without a genus model.
                'classify_url' => app(MangroveSegmentationService::class)->genusAvailable()
                    ? route('drone-imagery.classification.store', $layer->id)
                    : null,
                'save_url' => route('drone-imagery.edits.update', $layer->id),
                'confirm_url' => route('drone-imagery.confirm', $layer->id),
                'back_url' => route('drone-imagery.page', ['layer' => $layer->id]),
                'max_polygons' => self::MAX_EDIT_POLYGONS,
                'max_offset_m' => self::MAX_OFFSET_METRES,
                // First confirm: ask for the delineation details (genus) and submit the areas with the imagery.
                'needs_delineation' => self::needsDelineation($layer),
                // Approved: the editor only shows the imagery, its areas and the submitted delineation.
                'read_only' => $layer->isApproved(),
                // Name / genus / notes kept by "Save draft" (null until saved once).
                'delineation_draft' => $layer->delineation_details,
                // Barangay of the current mangrove areas (before submitting), refreshed when they are saved.
                'location' => self::needsDelineation($layer) ? $this->areasLocation($layer) : null,
                // Approved areas the survey overlaps, offered as "Re-survey of …" (refreshed when the areas are saved).
                'reassessment_candidates' => self::needsDelineation($layer) ? $this->reassessmentCandidates($layer) : [],
                // Pending delineations the areas overlap (e.g. drawn by hand before the flight): a warning only.
                'pending_overlaps' => $layer->isApproved() ? [] : $this->pendingOverlaps($layer, $viewer),
                // After submitting: what was submitted, shown read-only in the panel.
                'submitted_delineation' => $this->submittedDelineationSummary($layer, $viewer),
                'needs_expert_review' => ! $viewer->isExpert(),
                'max_delineation_areas' => DroneImageryDelineationPublisher::MAX_AREAS,
            ],
        ]);
    }

    public function preview(Request $request, int $layerId): BinaryFileResponse
    {
        // The owner (review editor), and admins: Map Layers shows it for layers still awaiting the owner's review,
        // which have no map tiles until they are confirmed.
        $layer = DroneImageryLayer::query()
            ->when(! $request->user()->isAdmin(), fn (Builder $query) => $query->where('user_id', $request->user()->id))
            ->findOrFail($layerId);

        $disk = Storage::disk('local');
        if ($layer->preview_path !== "drone-imagery/processed/{$layer->id}/preview.png" || ! $disk->exists($layer->preview_path)) {
            abort(404);
        }

        $response = response()->file($disk->path($layer->preview_path));
        $response->headers->set('Content-Type', 'image/png');
        // Short cache: re-processing the upload replaces the preview under the same URL.
        $response->headers->set('Cache-Control', 'private, max-age=300');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    /** Save the editor's draft. Opacity applies to the map straight away; mask and position need confirm(). */
    public function updateEdits(Request $request, int $layerId): JsonResponse
    {
        $layer = $this->reviewableLayer($request, $layerId);
        if ($layer instanceof JsonResponse) {
            return $layer;
        }

        [$edits, $opacity] = $this->validatedEdits($request, $layer);
        $draft = $this->draftDelineationDetails($request, $layer);
        $layer->update([
            'edits' => $edits,
            'display_opacity' => $opacity,
            ...$draft,
            ...self::renamedLayer($draft['delineation_details'] ?? null),
        ]);

        return response()->json([
            'id' => $layer->id,
            'name' => $layer->name,
            'status' => $layer->status,
            'has_pending_edits' => $layer->hasPendingEdits(),
        ]);
    }

    /** Save the edits and queue FinalizeDroneImagery to apply them and tile the imagery for the map. */
    public function confirm(Request $request, int $layerId): JsonResponse
    {
        $layer = $this->reviewableLayer($request, $layerId);
        if ($layer instanceof JsonResponse) {
            return $layer;
        }

        if ($layer->isSegmenting()) {
            return response()->json([
                'message' => 'Wait until AI segmentation finishes before applying new edits to this layer.',
            ], 409);
        }

        [$edits, $opacity] = $this->validatedEdits($request, $layer);
        if ($edits['mode'] !== 'remove' && $edits['polygons'] === []) {
            throw ValidationException::withMessages([
                'polygons' => $edits['mode'] === 'keep_ai'
                    ? 'There are no mangrove areas to crop the imagery to. Draw some, or choose another option.'
                    : 'Draw at least one area to keep, or switch to "Remove areas".',
            ]);
        }
        $delineationDetails = $this->validatedDelineationDetails($request, $layer);

        $layer->update([
            'edits' => $edits,
            'display_opacity' => $opacity,
            'status' => 'finalizing',
            'error_message' => null,
            ...self::renamedLayer($delineationDetails),
            // submitted_at tells a real "Confirm & submit" apart from details kept by "Save draft".
            ...($delineationDetails === null ? [] : ['delineation_details' => [
                ...$delineationDetails,
                'submitted_at' => now()->toIso8601String(),
            ]]),
        ]);

        try {
            FinalizeDroneImagery::dispatch($layer->id);
        } catch (Throwable $exception) {
            $layer->update([
                'status' => 'failed',
                'error_message' => 'Unable to queue the imagery for the map. Please try again later.',
            ]);
            Log::error('Unable to queue drone imagery finalizing.', [
                'layer_id' => $layer->id,
                'exception' => $exception,
            ]);

            return response()->json(['message' => 'The edits were saved but could not be queued for processing.'], 503);
        }

        return response()->json([
            'id' => $layer->id,
            'status' => $layer->fresh()->status,
            'redirect_url' => route('drone-imagery.page', ['layer' => $layer->id]),
        ], 202);
    }

    /**
     * The first confirm also submits the mangrove areas as a delineation (created by FinalizeDroneImagery
     * once tiled): it needs the genus present, like a hand-drawn one. Later confirms only rebuild the imagery.
     *
     * @return array{name: ?string, genera: array<int, string>, notes: ?string}|null
     */
    /**
     * "Save draft" keeps the delineation details (name, genus, notes) typed so far, so the editor reopens
     * with them. Unlike confirm, the genus may still be empty. Only while no delineation was submitted yet.
     *
     * @return array{delineation_details?: array{name: ?string, genera: array<int, string>, notes: ?string}}
     */
    private function draftDelineationDetails(Request $request, DroneImageryLayer $layer): array
    {
        if (! $request->has('delineation') || ! self::needsDelineation($layer)) {
            return [];
        }

        $validated = $request->validate([
            'delineation' => ['array'],
            'delineation.name' => ['nullable', 'string', 'max:191'],
            'delineation.genera' => ['nullable', 'array', 'max:20'],
            'delineation.genera.*' => ['string', 'max:100'],
            'delineation.notes' => ['nullable', 'string', 'max:5000'],
            'delineation.reassesses_delineation_id' => ['nullable', 'integer'],
        ]);

        // A draft keeps the choice only while the saved areas still overlap that area.
        $details = self::normalizedDelineationDetails($validated['delineation'] ?? []);
        if (isset($details['reassesses_delineation_id']) && ! $this->isReassessmentCandidate($layer, $details['reassesses_delineation_id'])) {
            unset($details['reassesses_delineation_id']);
        }

        return ['delineation_details' => $details];
    }

    /**
     * The name typed in the editor also renames the imagery, so Drone Upload lists it under that name.
     *
     * @return array{name?: string}
     */
    private static function renamedLayer(?array $details): array
    {
        $name = $details['name'] ?? null;

        return $name === null ? [] : ['name' => $name];
    }

    /** @return array{name: ?string, genera: array<int, string>, notes: ?string, reassesses_delineation_id?: int} */
    private static function normalizedDelineationDetails(array $details): array
    {
        // "Re-survey of" an approved area (DelineationReassessment); left out for a new area.
        $reassessesId = (int) ($details['reassesses_delineation_id'] ?? 0);

        return [
            'name' => trim((string) ($details['name'] ?? '')) ?: null,
            'genera' => collect($details['genera'] ?? [])
                ->map(fn ($genus) => trim((string) $genus))
                ->filter()
                ->unique()
                ->values()
                ->all(),
            'notes' => trim((string) ($details['notes'] ?? '')) ?: null,
            ...($reassessesId > 0 ? ['reassesses_delineation_id' => $reassessesId] : []),
        ];
    }

    private function validatedDelineationDetails(Request $request, DroneImageryLayer $layer): ?array
    {
        if (! self::needsDelineation($layer)) {
            return null;
        }

        $validated = $request->validate([
            'delineation' => ['required', 'array'],
            'delineation.name' => ['nullable', 'string', 'max:191'],
            'delineation.genera' => ['required', 'array', 'min:1', 'max:20'],
            'delineation.genera.*' => ['required', 'string', 'max:100'],
            'delineation.notes' => ['nullable', 'string', 'max:5000'],
            'delineation.reassesses_delineation_id' => ['nullable', 'integer'],
        ], [
            'delineation.required' => EndUserController::GENERA_REQUIRED_MESSAGE,
            'delineation.genera.required' => EndUserController::GENERA_REQUIRED_MESSAGE,
            'delineation.genera.min' => EndUserController::GENERA_REQUIRED_MESSAGE,
        ]);

        $areaCount = count(DroneImageryDelineationPublisher::areasOf($layer));
        if ($areaCount === 0) {
            throw ValidationException::withMessages([
                'areas' => 'There are no mangrove areas to submit. Run AI detection or draw the areas first.',
            ]);
        }
        if ($areaCount > DroneImageryDelineationPublisher::MAX_AREAS) {
            throw ValidationException::withMessages([
                'areas' => 'A delineation can hold up to '.DroneImageryDelineationPublisher::MAX_AREAS
                    ." areas; this imagery has {$areaCount}. Remove the smallest ones first.",
            ]);
        }

        $details = self::normalizedDelineationDetails($validated['delineation']);
        if ($details['genera'] === []) {
            throw ValidationException::withMessages(['delineation.genera' => EndUserController::GENERA_REQUIRED_MESSAGE]);
        }
        if (isset($details['reassesses_delineation_id']) && ! $this->isReassessmentCandidate($layer, $details['reassesses_delineation_id'])) {
            throw ValidationException::withMessages([
                'delineation.reassesses_delineation_id' => 'The mangrove areas no longer overlap the area chosen under "Survey of". Choose again.',
            ]);
        }

        return $details;
    }

    /**
     * Approved areas the layer's saved mangrove areas overlap (see DelineationReassessment::candidatesFor).
     *
     * @return array<int, array<string, mixed>>
     */
    private function reassessmentCandidates(DroneImageryLayer $layer): array
    {
        $areas = array_slice(DroneImageryDelineationPublisher::areasOf($layer), 0, DroneImageryDelineationPublisher::MAX_AREAS);

        return app(DelineationReassessment::class)->candidatesFor($areas);
    }

    /**
     * Pending delineations the layer's saved areas overlap, other than its own submitted one
     * (see DelineationReassessment::pendingOverlapsFor).
     *
     * @return array<int, array<string, mixed>>
     */
    private function pendingOverlaps(DroneImageryLayer $layer, User $viewer): array
    {
        $areas = array_slice(DroneImageryDelineationPublisher::areasOf($layer), 0, DroneImageryDelineationPublisher::MAX_AREAS);
        $own = Delineation::query()->where('drone_imagery_layer_id', $layer->id)->pluck('id')->all();

        return app(DelineationReassessment::class)->pendingOverlapsFor($areas, $viewer, $own);
    }

    private function isReassessmentCandidate(DroneImageryLayer $layer, int $delineationId): bool
    {
        return collect($this->reassessmentCandidates($layer))->contains('id', $delineationId);
    }

    /**
     * Barangay(s) of the layer's current mangrove areas, as the delineation will get them.
     *
     * @return array{text: ?string, status: string} status: matched | outside_boundaries | pending | none
     */
    private function areasLocation(DroneImageryLayer $layer): array
    {
        $areas = array_slice(DroneImageryDelineationPublisher::areasOf($layer), 0, DroneImageryDelineationPublisher::MAX_AREAS);
        if ($areas === []) {
            return ['text' => null, 'status' => 'none'];
        }

        try {
            $resolved = app(BoundaryResolver::class)->resolveFeatures(array_map(
                fn (array $area) => ['type' => 'area', 'coords' => $area['coords']],
                $areas
            ));
        } catch (Throwable $exception) {
            // Invalid geometry etc.: the panel says the location could not be identified.
            return ['text' => null, 'status' => 'outside_boundaries'];
        }

        return self::summarizeLocations($resolved);
    }

    /**
     * One line for all areas: their matched barangays, most areas first.
     *
     * @return array{text: ?string, status: string}
     */
    private static function summarizeLocations(array $features): array
    {
        $locations = collect($features)
            ->filter(fn ($feature) => ($feature['location_status'] ?? null) === 'matched' && ! empty($feature['location']))
            ->countBy(fn ($feature) => $feature['location'])
            ->sortDesc()
            ->keys();
        if ($locations->isNotEmpty()) {
            return ['text' => $locations->implode('; '), 'status' => 'matched'];
        }

        $pending = collect($features)->contains(fn ($feature) => ($feature['location_status'] ?? null) === 'pending');

        return ['text' => null, 'status' => $pending ? 'pending' : 'outside_boundaries'];
    }

    /** The delineation submitted from this imagery, for the editor panel (read-only). */
    private function submittedDelineationSummary(DroneImageryLayer $layer, User $viewer): ?array
    {
        $delineation = $layer->delineation;
        if ($delineation === null) {
            return null;
        }

        $features = $delineation->features ?? [];

        return [
            'id' => $delineation->id,
            'name' => $delineation->name,
            'notes' => $delineation->notes,
            'review_state' => $layer->reviewState(),
            'rejection_notes' => $delineation->is_rejected ? $delineation->rejection_notes : null,
            'genera' => collect($features)->flatMap(fn ($feature) => (array) ($feature['genera'] ?? []))
                ->filter(fn ($genus) => is_string($genus) && trim($genus) !== '')
                ->unique()
                ->values()
                ->all(),
            'area_count' => count($features),
            'location' => self::summarizeLocations($features),
            // An approved re-survey is drawn as the area it updated, so the link opens that area.
            'url' => ($delineation->isAppliedReassessment() && $delineation->reassessedDelineation
                ? $delineation->reassessedDelineation
                : $delineation)->delineateUrlFor($viewer, false),
            'reassesses' => $delineation->reassessedDelineation
                ? ['id' => $delineation->reassessedDelineation->id, 'name' => $delineation->reassessedDelineation->name ?: "Delineation {$delineation->reassesses_delineation_id}"]
                : null,
        ];
    }

    /** No delineation has been submitted from this imagery yet (nor is one waiting to be created). */
    public static function needsDelineation(DroneImageryLayer $layer): bool
    {
        return ! $layer->delineation()->exists();
    }

    /**
     * The review relies on the AI delineation. ProcessDroneImagery queues it, but a layer can end up under
     * review without it (e.g. prepared by a queue worker still running older code), so queue it here.
     * A failed run is not retried automatically: the editor offers "Retry AI detection".
     */
    private function queueMissingSegmentation(DroneImageryLayer $layer): void
    {
        if (
            ! config('ml.drone.auto_segment')
            || $layer->status !== 'awaiting_review'
            || $layer->segmentation_status !== null
            || ! $layer->mosaic_path
            || ! Storage::disk('local')->exists($layer->mosaic_path)
        ) {
            return;
        }

        $layer->update(['segmentation_status' => 'queued', 'segmentation_error' => null]);
        try {
            SegmentDroneImagery::dispatch($layer->id);
        } catch (Throwable $exception) {
            $layer->update([
                'segmentation_status' => 'failed',
                'segmentation_error' => 'Unable to queue AI detection. Please try again later.',
            ]);
            Log::error('Unable to queue missing drone imagery segmentation.', [
                'layer_id' => $layer->id,
                'exception' => $exception,
            ]);
        }
    }

    private function reviewableLayer(Request $request, int $layerId): DroneImageryLayer|JsonResponse
    {
        $layer = DroneImageryLayer::query()
            ->where('user_id', $request->user()->id)
            ->findOrFail($layerId);

        if (! $layer->isReviewable()) {
            return response()->json([
                'message' => $layer->isProcessing()
                    ? 'This imagery is still being processed. Try again when it has finished.'
                    : 'This imagery has no preview to edit. Upload it again.',
            ], 409);
        }

        if ($layer->isApproved()) {
            return response()->json(['message' => self::APPROVED_VIEW_ONLY_MESSAGE], 409);
        }

        return $layer;
    }

    /**
     * @return array{0: array{mode: string, polygons: array, offset: array{east_m: float, north_m: float}}, 1: float}
     */
    private function validatedEdits(Request $request, DroneImageryLayer $layer): array
    {
        $validated = $request->validate([
            // keep_ai: crop to the AI mangrove areas (the editor sends them as the polygons).
            'mode' => ['required', 'in:remove,keep,keep_ai'],
            'polygons' => ['present', 'array', 'max:'.self::MAX_EDIT_POLYGONS],
            'offset' => ['required', 'array'],
            'offset.east_m' => ['required', 'numeric', 'between:-'.self::MAX_OFFSET_METRES.','.self::MAX_OFFSET_METRES],
            'offset.north_m' => ['required', 'numeric', 'between:-'.self::MAX_OFFSET_METRES.','.self::MAX_OFFSET_METRES],
            'opacity' => ['required', 'numeric', 'between:0.1,1'],
        ]);

        return [[
            'mode' => $validated['mode'],
            'polygons' => $this->validatedRings($validated['polygons'], $layer, 'polygons'),
            'offset' => [
                'east_m' => round((float) $validated['offset']['east_m'], 2),
                'north_m' => round((float) $validated['offset']['north_m'], 2),
            ],
        ], round((float) $validated['opacity'], 2)];
    }

    /**
     * Check WGS84 [lng, lat] rings by hand (per-vertex validation rules are far too slow for detailed
     * shapes): enough points, inside the imagery (with room for the position offset), vertex budget.
     *
     * @return array<int, array<int, array{0: float, 1: float}>> unclosed rings rounded to 7 decimals
     */
    private function validatedRings(array $rings, DroneImageryLayer $layer, string $field): array
    {
        $bounds = $layer->preview_bounds;
        $margin = 0.01; // ~1 km, more than the largest allowed position offset
        $vertexCount = 0;
        $polygons = [];
        foreach ($rings as $index => $ring) {
            $label = 'Area '.($index + 1);
            if (! is_array($ring) || ! array_is_list($ring)) {
                throw ValidationException::withMessages([$field => "{$label} is not a list of points."]);
            }

            $points = [];
            foreach ($ring as $point) {
                if (! is_array($point) || count($point) !== 2 || ! is_numeric($point[0] ?? null) || ! is_numeric($point[1] ?? null)) {
                    throw ValidationException::withMessages([$field => "{$label} has an invalid point."]);
                }
                $lng = round((float) $point[0], 7);
                $lat = round((float) $point[1], 7);
                if (
                    $lng < $bounds['west'] - $margin || $lng > $bounds['east'] + $margin
                    || $lat < $bounds['south'] - $margin || $lat > $bounds['north'] + $margin
                ) {
                    throw ValidationException::withMessages([$field => "{$label} is outside the imagery."]);
                }
                $points[] = [$lng, $lat];
            }

            if (count($points) > 1 && $points[0] === end($points)) {
                array_pop($points);
            }
            if (count($points) < 3) {
                throw ValidationException::withMessages([$field => "{$label} needs at least 3 points."]);
            }

            $vertexCount += count($points);
            if ($vertexCount > self::MAX_EDIT_VERTICES) {
                throw ValidationException::withMessages([
                    $field => 'The areas have too many points (max '.self::MAX_EDIT_VERTICES.'). Simplify some shapes.',
                ]);
            }
            $polygons[] = $points;
        }

        return $polygons;
    }

    /**
     * Save the owner's corrections to the AI mangrove areas (removed, reshaped or added areas). They replace
     * the AI result everywhere it is used (map AI extent, "Use as delineation", statistics) and are kept when
     * the imagery is confirmed, until the owner runs the AI again.
     */
    public function updateSegmentation(Request $request, int $layerId, MangroveSegmentationService $segmentation): JsonResponse
    {
        $layer = $this->reviewableLayer($request, $layerId);
        if ($layer instanceof JsonResponse) {
            return $layer;
        }

        if ($layer->isSegmenting()) {
            return response()->json([
                'message' => 'Wait until AI detection finishes before editing the mangrove areas.',
            ], 409);
        }

        $validated = $request->validate([
            'areas' => ['present', 'array', 'max:'.self::MAX_EDIT_POLYGONS],
            'offset' => ['required', 'array'],
            'offset.east_m' => ['required', 'numeric', 'between:-'.self::MAX_OFFSET_METRES.','.self::MAX_OFFSET_METRES],
            'offset.north_m' => ['required', 'numeric', 'between:-'.self::MAX_OFFSET_METRES.','.self::MAX_OFFSET_METRES],
        ]);
        $rings = $this->validatedRings($validated['areas'], $layer, 'areas');

        $latitude = (((float) $layer->preview_bounds['south']) + ((float) $layer->preview_bounds['north'])) / 2;
        $features = [];
        $areaM2 = 0.0;
        foreach ($rings as $ring) {
            $areaM2 += $this->ringAreaM2($ring, $latitude);
            // Stored like SegmentationFeatureBuilder output: delineation areas in Leaflet [lat, lng] order.
            $features[] = ['type' => 'area', 'coords' => array_map(fn (array $point) => [$point[1], $point[0]], $ring)];
        }

        // Genus results from before the classification got its own column are dropped from the areas' stats.
        $previous = array_diff_key($layer->segmentation_stats ?? [], array_flip(DroneImageryLayer::CLASSIFICATION_STAT_KEYS));
        $areaHa = round($areaM2 / 10000, 3);
        $surveyedHa = (float) ($previous['surveyed_area_ha'] ?? 0);
        $stats = [
            ...$previous,
            'mangrove_area_ha' => $areaHa,
            'feature_area_ha' => $areaHa,
            'feature_count' => count($features),
            'polygon_count' => count($features),
            'mangrove_coverage_percent' => $surveyedHa > 0 ? round(min(100, $areaHa / $surveyedHa * 100), 2) : 0,
            'offset' => [
                'east_m' => round((float) $validated['offset']['east_m'], 2),
                'north_m' => round((float) $validated['offset']['north_m'], 2),
            ],
            'edited' => true,
            'edited_at' => now()->toIso8601String(),
        ];
        // The genus suggestion follows the corrected areas (recounted from the genus map of the last
        // classification). While the classification still runs, it counts inside these areas when it finishes.
        $classification = $layer->classification_stats;
        if ($layer->classification_status === 'ready' && is_array($classification) && array_key_exists('genus_suggestion', $classification)) {
            $classification['genus_suggestion'] = $this->recountedGenusSuggestion(
                $layer, $rings, $stats['offset'], $classification['genus_suggestion'], $segmentation
            );
        }

        $path = "drone-imagery/processed/{$layer->id}/ai_extent.json";
        Storage::disk('local')->put($path, json_encode(['features' => $features, 'stats' => $stats], JSON_UNESCAPED_SLASHES));
        $layer->update([
            'segmentation_status' => 'ready',
            'segmentation_path' => $path,
            'segmentation_stats' => $stats,
            'segmentation_error' => null,
            'segmented_at' => now(), // also the cache key the map uses for the AI extent
            ...($layer->classification_status === 'ready' ? ['classification_stats' => $classification] : []),
        ]);

        return response()->json([
            'id' => $layer->id,
            ...$this->segmentationPayload($layer),
            // The corrected areas may sit in another barangay: refresh the panel's location.
            'location' => self::needsDelineation($layer) ? $this->areasLocation($layer) : null,
            'reassessment_candidates' => self::needsDelineation($layer) ? $this->reassessmentCandidates($layer) : [],
            'pending_overlaps' => $layer->isApproved() ? [] : $this->pendingOverlaps($layer, $request->user()),
        ]);
    }

    /**
     * Live genus suggestion while the owner edits: recounts the unsaved areas from the genus map and returns
     * the result without saving anything (the editor calls it shortly after each change).
     */
    public function previewGenusSuggestion(Request $request, int $layerId, MangroveSegmentationService $segmentation): JsonResponse
    {
        $layer = $this->reviewableLayer($request, $layerId);
        if ($layer instanceof JsonResponse) {
            return $layer;
        }

        if ($layer->isRunningAi() || $layer->classification_status !== 'ready') {
            return response()->json([
                'message' => 'Wait until genus detection finishes.',
            ], 409);
        }

        $validated = $request->validate([
            'areas' => ['present', 'array', 'max:'.self::MAX_EDIT_POLYGONS],
            'offset' => ['required', 'array'],
            'offset.east_m' => ['required', 'numeric', 'between:-'.self::MAX_OFFSET_METRES.','.self::MAX_OFFSET_METRES],
            'offset.north_m' => ['required', 'numeric', 'between:-'.self::MAX_OFFSET_METRES.','.self::MAX_OFFSET_METRES],
        ]);
        $rings = $this->validatedRings($validated['areas'], $layer, 'areas');
        $previous = $layer->classification_stats['genus_suggestion'] ?? null;

        $suggestion = $this->recountedGenusSuggestion($layer, $rings, [
            'east_m' => round((float) $validated['offset']['east_m'], 2),
            'north_m' => round((float) $validated['offset']['north_m'], 2),
        ], $previous, $segmentation);
        if (is_array($suggestion)) {
            unset($suggestion['recounted_at']);
            $suggestion['preview'] = true; // follows the unsaved areas; stored only when they are saved
        }

        return response()->json(['genus_suggestion' => $suggestion]);
    }

    /**
     * The genus suggestion for the owner's corrected areas: counted from the per-pixel genus map that the
     * last classification saved (ml/predict_genus.py --recount, no model run). Without a map (older results,
     * no genus model) or when the recount fails, the previous suggestion is kept and marked as not following
     * the edits.
     *
     * @param  array<int, array<int, array{0: float, 1: float}>>  $lngLatRings
     * @param  array{east_m: float, north_m: float}  $offset
     */
    private function recountedGenusSuggestion(
        DroneImageryLayer $layer,
        array $lngLatRings,
        array $offset,
        mixed $previous,
        MangroveSegmentationService $segmentation,
    ): mixed {
        if (! is_array($previous) || isset($previous['error'])) {
            return $previous;
        }

        $disk = Storage::disk('local');
        if (! $disk->exists($layer->genusLabelsPath()) || ! $disk->exists($layer->genusLabelsMetaPath())) {
            return [...$previous, 'recountable' => false];
        }

        if ($lngLatRings === []) {
            // Every area removed: nothing left to suggest a genus for.
            return [...$previous, 'genera' => [], 'probabilities' => [], 'labeled_percent' => 0.0,
                'probability_basis' => 'none', 'recountable' => true, 'recounted_at' => now()->toIso8601String()];
        }

        try {
            $result = $segmentation->recountGenera(
                $disk->path($layer->genusLabelsPath()),
                $disk->path($layer->genusLabelsMetaPath()),
                $lngLatRings,
                $offset,
            );
        } catch (Throwable $exception) {
            Log::warning('Recounting the genus suggestion for edited areas failed.', [
                'layer_id' => $layer->id,
                'exception' => $exception,
            ]);

            return [...$previous, 'recount_failed' => true];
        }

        return [
            ...MangroveSegmentationService::genusSuggestionFromResult($result),
            'recountable' => true,
            'recounted_at' => now()->toIso8601String(),
        ];
    }

    /** Planar ring area at survey scale (local equirectangular projection around $latitude). */
    private function ringAreaM2(array $ring, float $latitude): float
    {
        $metresPerDegree = 111319.49;
        $cos = cos(deg2rad($latitude));
        $twice = 0.0;
        $count = count($ring);
        foreach ($ring as $index => [$lng, $lat]) {
            [$nextLng, $nextLat] = $ring[($index + 1) % $count];
            $twice += ($lng * $cos * $metresPerDegree) * ($nextLat * $metresPerDegree)
                - ($nextLng * $cos * $metresPerDegree) * ($lat * $metresPerDegree);
        }

        return abs($twice) / 2;
    }

    public function destroy(Request $request, int $layerId): JsonResponse
    {
        $viewer = $request->user();
        $layer = DroneImageryLayer::query()->with('user')->findOrFail($layerId);

        if ((int) $layer->user_id !== (int) $viewer->id) {
            // Someone else's published imagery: hide it from the viewer's own map only.
            if ($viewer->isAdmin() || ! DroneImageryLayer::query()->published()->whereKey($layer->id)->exists()) {
                abort(404);
            }

            $layer->hiddenByUsers()->syncWithoutDetaching([$viewer->id]);

            return response()->json(['action' => 'hidden']);
        }

        if ($layer->isProcessing()) {
            return response()->json([
                'message' => 'Wait until TIFF processing finishes before deleting this layer.',
            ], 409);
        }

        if ($layer->isRunningAi()) {
            return response()->json([
                'message' => 'Wait until AI detection finishes before deleting this layer.',
            ], 409);
        }

        // The delineation drawn from this imagery goes with it (whatever its review state). Experts hear about a
        // resident's, like when the resident deletes the delineation itself; an expert's own needs no notice.
        $removed = Delineation::query()->where('drone_imagery_layer_id', $layer->id)->get();
        foreach ($removed as $delineation) {
            $name = $delineation->name ?: 'Delineation #'.$delineation->id;
            $status = $delineation->is_approved ? 'approved' : ($delineation->is_rejected ? 'rejected' : 'pending');
            $rejectedBy = $delineation->rejected_by;
            $delineation->delete();

            if (! $viewer->isExpert()) {
                DelineationWithdrawn::notifyExperts($name, $status, $rejectedBy, $viewer->name);
            }
        }

        $layer->deleteWithStoredFiles();

        return response()->json(['action' => 'deleted', 'deleted_delineations' => $removed->count()]);
    }

    /**
     * "Stop processing" on Drone Upload (the owner only). What stops depends on the step:
     * - preparing a new upload (queued / processing): the upload is deleted, there is nothing usable yet;
     * - finalizing after the review: the layer fails with FinalizeDroneImagery::STOPPED_MESSAGE, keeping its
     *   mosaic and areas, so confirming again finishes it;
     * - AI mangrove areas or genus detection: that step is marked "Stopped by you." and can be run again
     *   from the review editor.
     * A job running right now is asked to stop (ProcessingStop; it ends its command within a second and does
     * the above itself, so the answer is "stopping"); a job still waiting in the queue is handled here at once
     * and skips itself when its turn comes.
     */
    public function stopProcessing(Request $request, int $layerId): JsonResponse
    {
        $layer = DroneImageryLayer::query()->where('user_id', $request->user()->id)->findOrFail($layerId);
        if (! $layer->isProcessing() && ! $layer->isRunningAi()) {
            return response()->json(['message' => 'This imagery is not being processed any more.'], 409);
        }

        $key = ProcessingStop::droneKey($layer->id);
        ProcessingStop::request($key);
        if (ProcessingStop::isRunning($key)) {
            return response()->json([
                'state' => 'stopping',
                'message' => 'Stopping… this takes a few seconds.',
            ], 202);
        }

        if ($layer->status === 'finalizing') {
            $layer->update(['status' => 'failed', 'error_message' => FinalizeDroneImagery::STOPPED_MESSAGE]);

            return response()->json(['state' => 'stopped', 'message' => 'Finishing was stopped. Confirm the review again to finish it.']);
        }

        if ($layer->isProcessing()) {
            $layer->deleteWithStoredFiles();

            return response()->json(['state' => 'deleted', 'message' => "Processing stopped and \"{$layer->name}\" was removed."]);
        }

        if ($layer->isSegmenting()) {
            $layer->update(['segmentation_status' => 'failed', 'segmentation_error' => ProcessingStopped::MESSAGE]);
        }
        if ($layer->isClassifying()) {
            $layer->update([
                'classification_status' => 'failed',
                'classification_stats' => ['genus_suggestion' => ['error' => ProcessingStopped::MESSAGE]],
                'classification_error' => ProcessingStopped::MESSAGE,
            ]);
        }

        return response()->json(['state' => 'stopped', 'message' => 'AI detection was stopped. You can run it again from the review editor.']);
    }

    public function tile(Request $request, int $layerId, int $z, int $x, int $y): Response|BinaryFileResponse
    {
        $viewer = $request->user();
        $layer = $this->visibleLayersQuery($viewer)
            ->where('status', 'ready')
            ->whereDoesntHave('hiddenByUsers', fn (Builder $query) => $query->whereKey($viewer->id))
            ->findOrFail($layerId);

        return $this->tileResponse($layer, $z, $x, $y);
    }

    /**
     * Landing page (guests): tiles of published imagery only (an expert's, or a resident's whose
     * delineation an expert approved). Anything else is a 404, as if it did not exist.
     */
    public function publicTile(int $layerId, int $z, int $x, int $y): Response|BinaryFileResponse
    {
        $layer = DroneImageryLayer::query()->published()->findOrFail($layerId);

        return $this->tileResponse($layer, $z, $x, $y);
    }

    private function tileResponse(DroneImageryLayer $layer, int $z, int $x, int $y): Response|BinaryFileResponse
    {
        if (
            $z < $layer->zoom_min || $z > $layer->zoom_max
            || $x < 0 || $y < 0
            || $layer->tiles_path !== "drone-imagery/tiles/{$layer->id}"
        ) {
            abort(404);
        }

        $tileCount = 2 ** $z;
        if ($x >= $tileCount || $y >= $tileCount) {
            abort(404);
        }

        $tilePath = Storage::disk('local')->path("{$layer->tiles_path}/{$z}/{$x}/{$y}.png");
        if (is_file($tilePath)) {
            $fileResponse = response()->file($tilePath);
            $fileResponse->headers->set('Content-Type', 'image/png');
            $fileResponse->headers->set('Cache-Control', 'private, max-age=86400');
            $fileResponse->headers->set('X-Content-Type-Options', 'nosniff');

            return $fileResponse;
        }

        return response(base64_decode(self::TRANSPARENT_PNG, true), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
