<?php

namespace App\Http\Controllers;

use App\Models\Analysis;
use App\Models\Delineation;
use App\Models\DelineationAnnualObservation;
use App\Models\DroneImageryLayer;
use App\Models\PlantingRecommendation;
use App\Models\User;
use App\Models\UserActivity;
use App\Notifications\DelineationSubmittedForReview;
use App\Notifications\DelineationWithdrawn;
use App\Services\ApprovedCoverageStats;
use App\Services\BoundaryResolver;
use App\Services\DelineationObservationRecorder;
use App\Services\DelineationReassessment;
use App\Services\FieldWeatherService;
use App\Services\MangroveComparison;
use App\Services\MangroveHistoryStats;
use App\Services\MunicipalityBounds;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Illuminate\Validation\ValidationException;

class EndUserController extends Controller
{
    private const MAP_FEATURES_PER_DELINEATION = 20;

    /** Expert Recommender-tab entries linked to a delineation (shown in its details panel). */
    private const PLANTING_RECOMMENDATIONS_RELATION = 'plantingRecommendations.user:id,name';

    /** Just what the AI canopy shares per genus need (DroneImageryLayer::genusCanopyShares). */
    private const DRONE_CANOPY_RELATION = 'droneImageryLayer:id,classification_status,classification_stats';

    /** Same cap as the expert Recommender tab. */
    private const PLANTING_RECOMMENDATIONS_MAP_LIMIT = 300;

    public const GENERA_REQUIRED_MESSAGE = 'Select at least one Mangrove Genus Present before saving.';

    /**
     * Every newly saved feature must record at least one non-blank genus.
     *
     * @param  array<int, array{genera?: mixed}>  $features
     */
    public static function assertFeaturesHaveGenera(array $features): void
    {
        foreach ($features as $feature) {
            $genera = array_filter(
                (array) ($feature['genera'] ?? []),
                fn ($genus) => is_string($genus) && trim($genus) !== ''
            );

            if ($genera === []) {
                throw ValidationException::withMessages([
                    'genera' => self::GENERA_REQUIRED_MESSAGE,
                ]);
            }
        }
    }

    /**
     * Dashboard "Field conditions" card, loaded after the page (the forecast may take a moment).
     * lat/lng come from the browser when the user shares their location; without them it is the default place.
     */
    public function fieldConditions(Request $request, FieldWeatherService $weather)
    {
        $validated = $request->validate([
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
        ]);
        $hasLocation = isset($validated['lat'], $validated['lng']);

        $forecast = $weather->forecast(
            $hasLocation ? (float) $validated['lat'] : null,
            $hasLocation ? (float) $validated['lng'] : null,
        );

        return response()
            ->view('users.partials.field-conditions', ['forecast' => $forecast])
            ->header('Cache-Control', 'private, max-age=300');
    }

    public function dashboard()
    {
        $data = $this->buildDashboardData();
        $data['page'] = 'dashboard';
        $data += $this->buildContributorData(Auth::user());
        // Satellite hectares per year (Global Mangrove Watch), shown beside the approved-area trend when enabled.
        $data['mangroveHistory'] = config('map.mangrove_history.enabled')
            ? app(MangroveHistoryStats::class)->summary()
            : null;
        // Municipalities of the province with no approved area yet (needs the imported boundaries).
        $reported = array_filter(array_column($data['municipalityReport'], 'name'));
        $data['municipalitiesWithoutAreas'] = array_values(array_diff(
            array_keys(app(MunicipalityBounds::class)->all()),
            $reported,
        ));
        sort($data['municipalitiesWithoutAreas'], SORT_NATURAL | SORT_FLAG_CASE);
        // "Compared with official figures": PSA/provincial totals, satellite per municipality, AI accuracy.
        $data['comparison'] = app(MangroveComparison::class)->summary();
        // Mangrove Area Over Time's "Include previous data" switch: the province's satellite hectares per year (read even
        // while the satellite chart and map layer are switched off).
        $history = $data['mangroveHistory'] ?? app(MangroveHistoryStats::class)->summary();
        $data['previousDataTrend'] = $history === null ? null : [
            'years' => $history['years'],
            'hectares' => $history['total_ha'],
            'source' => $history['source'],
            'province' => $history['province'],
        ];

        return view('users.dashboard', $data);
    }

    /**
     * Community contributor stats for resident/expert dashboards (approved work only).
     */
    private function buildContributorData(User $user): array
    {
        $myApprovedCount = Delineation::approved()->where('user_id', $user->id)->count();

        $myContributorRank = null;
        if ($myApprovedCount > 0) {
            $myContributorRank = Delineation::approved()
                ->select('user_id')
                ->groupBy('user_id')
                ->havingRaw('COUNT(*) > ?', [$myApprovedCount])
                ->get()
                ->count() + 1;
        }

        return [
            'communityContributors' => Delineation::approved()->distinct()->count('user_id'),
            'activeContributorsThisMonth' => Delineation::approved()
                ->where('approved_at', '>=', now()->subMonth())
                ->distinct()
                ->count('user_id'),
            'myContributorRank' => $myContributorRank,
            'topContributors' => Delineation::approved()
                ->selectRaw('user_id, COUNT(*) as approved_count')
                ->with('user:id,name,role')
                ->groupBy('user_id')
                ->orderByDesc('approved_count')
                ->take(5)
                ->get(),
        ];
    }

    public function map()
    {
        if ($redirect = $this->expertVariantRedirect('map', 'expert.map')) {
            return $redirect;
        }

        $data = $this->buildDashboardData();
        $data['page'] = 'map';
        // Where each municipality is, so the year slider's place picker can zoom to it.
        $data['municipalityBounds'] = app(MunicipalityBounds::class)->all();
        // The year slider's "Compare with previous data": share of the approved areas the satellite record also has.
        $comparison = app(MangroveComparison::class)->summary();
        $data['satelliteAgreement'] = [
            'total' => $comparison['agreement']['agreement'] ?? null,
            'places' => (object) collect($comparison['municipalities'])
                ->pluck('agreement', 'name')
                ->filter(fn ($share) => $share !== null)
                ->all(),
        ];
        $data['plantingRecommendationsForMap'] = PlantingRecommendation::query()
            ->visibleOnMapTo(Auth::user())
            ->with(['user:id,name', 'delineation:id,name'])
            ->latest()
            ->limit(self::PLANTING_RECOMMENDATIONS_MAP_LIMIT)
            ->get()
            // Site notes are the expert's working notes; the map popup does not show them.
            ->map(fn (PlantingRecommendation $recommendation) => Arr::except($recommendation->toMapPayload(), ['site_notes']))
            ->values();

        return view('users.map', $data);
    }

    public function delineate()
    {
        if ($redirect = $this->expertVariantRedirect('delineate', 'expert.delineate')) {
            return $redirect;
        }

        $data = $this->buildDashboardData();
        $data['page'] = 'delineate';

        return view('users.delineate', $data);
    }

    /**
     * Experts have their own Map/Delineate under /expert (ExpertController calls these same methods there):
     * the resident address sends them to theirs, keeping the query (?delineation=ID, ?compare=previous, ...).
     */
    private function expertVariantRedirect(string $residentRoute, string $expertRoute): ?RedirectResponse
    {
        $request = request();
        if (! $request->routeIs($residentRoute) || ! $request->user()?->isExpert()) {
            return null;
        }

        return redirect()->route($expertRoute, $request->query());
    }

    /**
     * Delineation saves accidentally duplicated the entire map into `features` (100k+ entries).
     * Keep map payloads small: valid geometries only, deduped, capped per record.
     */
    public static function sanitizeFeaturesForMap(mixed $features): array
    {
        if (! is_array($features)) {
            return [];
        }

        $out = [];
        $seen = [];

        foreach ($features as $feature) {
            if (! is_array($feature)) {
                continue;
            }

            $type = $feature['type'] ?? null;
            if (! in_array($type, ['point', 'line', 'area'], true)) {
                continue;
            }

            $coords = $feature['coords'] ?? null;
            if (! is_array($coords) || $coords === []) {
                continue;
            }

            $key = $type.':'.json_encode($coords);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = [
                'type' => $type,
                'coords' => $coords,
                'location' => $feature['location'] ?? null,
                'genera' => is_array($feature['genera'] ?? null) ? $feature['genera'] : [],
            ];

            if (count($out) >= self::MAP_FEATURES_PER_DELINEATION) {
                break;
            }
        }

        return $out;
    }

    private function delineationPayloadForMap(Delineation $delineation, array $extra = []): array
    {
        $latestRevision = $delineation->relationLoaded('latestRevision') ? $delineation->latestRevision : null;

        // Residents only see expert recommendations on approved delineations (same rule as the panel row).
        $viewer = request()->user();
        $plantingRecommendations = ($viewer?->isExpert() || $delineation->is_approved)
            ? $delineation->loadMissing(self::PLANTING_RECOMMENDATIONS_RELATION)->plantingRecommendations
                ->map(fn (PlantingRecommendation $recommendation) => $recommendation->toDelineationPanelPayload())
                ->values()
                ->all()
            : [];

        $payload = array_merge(Arr::except($delineation->toArray(), ['latest_revision', 'drone_imagery_layer']), $extra, [
            'planting_recommendations' => $plantingRecommendations,
            'features' => self::sanitizeFeaturesForMap($delineation->features),
            // For the year slider's municipality picker (the features above are sent without location details).
            'municipality' => ApprovedCoverageStats::municipalityName(is_array($delineation->features) ? $delineation->features : []),
            'user_name' => $delineation->user?->name ?? null,
            'created_by' => $delineation->user?->name ?? null,
            'approved_by_name' => $delineation->approvedBy?->name ?? $delineation->approved_by_name ?? null,
            'last_revised_by_name' => $latestRevision?->reviser?->name,
            'last_revised_at' => $latestRevision?->created_at?->toIso8601String(),
            // Drawn from drone imagery: the AI's canopy share per genus ("Mangrove Genus Present").
            'genus_canopy' => $delineation->drone_imagery_layer_id
                ? $delineation->loadMissing(self::DRONE_CANOPY_RELATION)->droneImageryLayer?->genusCanopyShares()
                : null,
            // Rejected delineations: experts may remove them from this moment on (the resident is told).
            'removable_after' => $delineation->rejectedRemovableAt()?->toIso8601String(),
            // A drone re-survey of an area already on the map (the panel's Source says which).
            'reassesses' => $delineation->reassesses_delineation_id && $delineation->reassessedDelineation
                ? [
                    'id' => $delineation->reassessedDelineation->id,
                    'name' => $delineation->reassessedDelineation->name ?: "Delineation {$delineation->reassessedDelineation->id}",
                ]
                : null,
            // Pending: other delineations it overlaps, so a review catches the same mangroves mapped twice.
            'overlaps' => $this->overlapsForPanel($delineation, $viewer),
        ]);
        unset($payload['reassessed_delineation']); // loaded above; the panel only needs id and name

        if ($delineation->relationLoaded('user') || $delineation->user !== null) {
            $payload['user'] = $delineation->user?->only(['id', 'name', 'role']);
        }

        return $payload;
    }

    /** One instance per request, so the overlap pool is loaded once for the whole map payload. */
    private ?DelineationReassessment $reassessment = null;

    /**
     * Delineations a pending one overlaps, for its owner and experts (DelineationReassessment::overlapsOf).
     *
     * @return array<int, array<string, mixed>>
     */
    private function overlapsForPanel(Delineation $delineation, ?User $viewer): array
    {
        if ($viewer === null || $delineation->is_approved || $delineation->is_rejected
            || (! $viewer->isExpert() && $delineation->user_id !== $viewer->id)) {
            return [];
        }

        return ($this->reassessment ??= app(DelineationReassessment::class))->overlapsOf($delineation, $viewer);
    }

    private function userCanViewDelineationOnMap(User $user, Delineation $delineation): bool
    {
        if ($user->isExpert()) {
            return $delineation->user_id === $user->id
                || $delineation->user?->role === 'end_user';
        }

        return $delineation->user_id === $user->id
            || ($delineation->is_approved && ! $delineation->is_rejected);
    }

    /**
     * @param  Collection<int, array<string, mixed>>|array<int, array<string, mixed>>  $records
     * @return Collection<int, array<string, mixed>>
     */
    private function prependUniqueDelineationPayload($records, array $payload): Collection
    {
        $collection = collect($records);

        if ($collection->contains(fn (array $row) => (int) ($row['id'] ?? 0) === (int) $payload['id'])) {
            return $collection->values();
        }

        return $collection->prepend($payload)->values();
    }

    /**
     * @return array{0: Collection, 1: Collection, 2: Collection|LazyCollection, 3: ?array, 4: ?int}
     */
    private function applyFocusDelineationForMap(
        User $user,
        $delineations,
        $approvedDelineationsForMap,
        $residentDelineationsForMap,
    ): array {
        $focusId = request()->integer('delineation');
        if (! $focusId) {
            return [$delineations, $approvedDelineationsForMap, $residentDelineationsForMap, null, null];
        }

        $focus = Delineation::with(['user:id,name,role', 'approvedBy:id,name', 'latestRevision.reviser:id,name'])->find($focusId);
        // An approved drone re-survey (e.g. from its approval notice) is shown as the area it updated.
        if ($focus?->isAppliedReassessment()) {
            $focus = Delineation::with(['user:id,name,role', 'approvedBy:id,name', 'latestRevision.reviser:id,name'])
                ->find($focus->reassesses_delineation_id) ?? $focus;
            $focusId = $focus->id;
        }
        if (! $focus || ! $this->userCanViewDelineationOnMap($user, $focus)) {
            return [$delineations, $approvedDelineationsForMap, $residentDelineationsForMap, null, $focusId];
        }

        $payload = $this->delineationPayloadForMap($focus);

        if ($user->isExpert()) {
            if ($focus->user_id === $user->id) {
                $delineations = $this->prependUniqueDelineationPayload($delineations, $payload);
            } else {
                $residentDelineationsForMap = $this->prependUniqueDelineationPayload($residentDelineationsForMap, $payload);
            }
        } elseif ($focus->user_id === $user->id) {
            $delineations = $this->prependUniqueDelineationPayload($delineations, $payload);
        } elseif ($focus->is_approved) {
            $approvedDelineationsForMap = $this->prependUniqueDelineationPayload($approvedDelineationsForMap, array_merge($payload, [
                'is_system' => true,
                'approved' => true,
                'is_approved' => true,
            ]));
        }

        return [$delineations, $approvedDelineationsForMap, $residentDelineationsForMap, $payload, $focusId];
    }

    /**
     * The delineations the map draws for this user: their own, the approved ones of others, and (experts)
     * residents' delineations. Shared by the page render and mapDelineations (refresh after a change).
     *
     * @return array{delineations: Collection, approvedDelineations: Collection, approvedDelineationsForMap: Collection, residentDelineationsForMap: Collection}
     */
    private function mapDelineationData(User $user): array
    {
        // Approved drone re-surveys are left out: their boundary is shown on the area they reassess.
        $delineationModels = Delineation::fetchForMap(
            $user->delineations()->withoutAppliedReassessments()->with(['user:id,name,role', 'approvedBy:id,name']),
            Delineation::MAP_QUERY_LIMIT_OWN,
            ['latestRevision.reviser:id,name', self::PLANTING_RECOMMENDATIONS_RELATION, self::DRONE_CANOPY_RELATION]
        );
        $delineations = $delineationModels
            ->map(fn (Delineation $d) => $this->delineationPayloadForMap($d))
            ->values();

        $approvedForMapModels = Delineation::fetchForMap(
            Delineation::approved()->withoutAppliedReassessments()->where('user_id', '!=', $user->id)->with(['user:id,name,role', 'approvedBy:id,name']),
            Delineation::MAP_QUERY_LIMIT,
            [self::PLANTING_RECOMMENDATIONS_RELATION, self::DRONE_CANOPY_RELATION]
        );

        $approvedDelineations = $approvedForMapModels;

        $approvedDelineationsForMap = $approvedForMapModels
            ->map(fn (Delineation $d) => $this->delineationPayloadForMap($d, [
                'is_system' => true,
                'approved' => true,
                'is_approved' => true,
            ]))
            ->values();

        $residentDelineationsForMap = collect();
        if ($user->isExpert()) {
            $residentDelineationsForMap = Delineation::fetchResidentDelineationsForExpertMap()
                ->load(['user:id,name,role', 'approvedBy:id,name', 'latestRevision.reviser:id,name', self::PLANTING_RECOMMENDATIONS_RELATION, self::DRONE_CANOPY_RELATION])
                ->map(fn (Delineation $d) => $this->delineationPayloadForMap($d))
                ->values();
        }

        return [
            'delineations' => $delineations,
            'approvedDelineations' => $approvedDelineations,
            'approvedDelineationsForMap' => $approvedDelineationsForMap,
            'residentDelineationsForMap' => $residentDelineationsForMap,
        ];
    }

    /**
     * The map's delineation data as JSON, so the map can redraw right after a save, edit, review or
     * removal without reloading the page (refreshMapData in workspace-scripts).
     */
    public function mapDelineations(): JsonResponse
    {
        $data = $this->mapDelineationData(Auth::user());

        return response()->json([
            'delineations' => $data['delineations'],
            'approvedDelineationsForMap' => $data['approvedDelineationsForMap'],
            'residentDelineationsForMap' => $data['residentDelineationsForMap'],
        ])->header('Cache-Control', 'no-store');
    }

    public function buildDashboardData(): array
    {
        $user = Auth::user();

        $userAnalyses = Analysis::where('user_id', $user->id)
            ->latest()
            ->get();

        $totalAnalyses = $userAnalyses->count();
        $completedAnalyses = $userAnalyses->where('status', 'completed')->count();
        $pendingAnalyses = $userAnalyses->where('status', 'pending')->count();
        $failedAnalyses = $userAnalyses->where('status', 'failed')->count();
        $recentAnalyses = $userAnalyses->take(5);

        // The AI runs on drone uploads: count the user's uploads and those it has mapped.
        $droneStatusCounts = DroneImageryLayer::where('user_id', $user->id)
            ->selectRaw('segmentation_status, count(*) as total')
            ->groupBy('segmentation_status')
            ->pluck('total', 'segmentation_status');
        $droneUploadCount = (int) $droneStatusCounts->sum();
        $droneAiMappedCount = (int) ($droneStatusCounts['ready'] ?? 0);

        // Coverage figures come from expert-approved delineations, system-wide, in hectares.
        $coverage = app(ApprovedCoverageStats::class)->summary();
        $totalCoverage = $coverage['area_ha'];
        $approvedAreaCount = $coverage['area_count'];
        $genusCount = count($coverage['genera']);
        $genusLabels = array_keys(array_slice($coverage['genera'], 0, 10, true));
        $genusSeries = array_values(array_slice($coverage['genera'], 0, 10, true));
        $trendYears = array_keys($coverage['trend']);
        $trendValues = array_values($coverage['trend']);

        // Change over the last year of the trend, when there is a previous year to compare with.
        $coverageChangePct = null;
        if (count($trendValues) >= 2 && $trendValues[count($trendValues) - 2] > 0) {
            $previous = $trendValues[count($trendValues) - 2];
            $coverageChangePct = round(($trendValues[count($trendValues) - 1] - $previous) / $previous * 100, 1);
        }

        [
            'delineations' => $delineations,
            'approvedDelineations' => $approvedDelineations,
            'approvedDelineationsForMap' => $approvedDelineationsForMap,
            'residentDelineationsForMap' => $residentDelineationsForMap,
        ] = $this->mapDelineationData($user);

        [
            $delineations,
            $approvedDelineationsForMap,
            $residentDelineationsForMap,
            $focusDelineationRecord,
            $focusDelineationId,
        ] = $this->applyFocusDelineationForMap(
            $user,
            $delineations,
            $approvedDelineationsForMap,
            $residentDelineationsForMap,
        );

        return [
            'user' => $user,
            'totalAnalyses' => $totalAnalyses,
            'completedAnalyses' => $completedAnalyses,
            'pendingAnalyses' => $pendingAnalyses,
            'failedAnalyses' => $failedAnalyses,
            'recentAnalyses' => $recentAnalyses,
            'droneUploadCount' => $droneUploadCount,
            'droneAiMappedCount' => $droneAiMappedCount,
            'totalCoverage' => $totalCoverage,
            'approvedAreaCount' => $approvedAreaCount,
            'coverageChangePct' => $coverageChangePct,
            'genusCount' => $genusCount,
            'genusLabels' => $genusLabels,
            'genusSeries' => $genusSeries,
            'trendYears' => $trendYears,
            'trendValues' => $trendValues,
            // The same trend per municipality, for the place picker on the map's year slider.
            'trendByMunicipality' => $coverage['trend_by_municipality'],
            // Dashboard report: approved areas per municipality, and every genus with its areas and hectares.
            'municipalityReport' => $coverage['by_municipality'],
            'generaCounts' => $coverage['genera'],
            'generaHectares' => $coverage['genera_ha'],
            'delineations' => $delineations,
            'dashboardDelineations' => $user->isExpert() ? $residentDelineationsForMap : $delineations,
            'approvedDelineations' => $approvedDelineations,
            'approvedDelineationsForMap' => $approvedDelineationsForMap,
            'residentDelineationsForMap' => $residentDelineationsForMap,
            'focusDelineationId' => $focusDelineationId,
            'focusDelineationRecord' => $focusDelineationRecord,
        ];
    }

    public function storeDelineation(Request $request, BoundaryResolver $boundaryResolver)
    {
        $data = $request->validate([
            'features' => ['required', 'array', 'min:1', 'max:20'],
            'features.*.type' => ['required', 'string', 'in:point,line,area'],
            'features.*.coords' => ['required', 'array', 'min:1'],
            'features.*.location' => ['nullable', 'string', 'max:255'],
            'features.*.genera' => ['nullable', 'array'],
            'features.*.genera.*' => ['string', 'max:100'],
            'name' => ['required', 'string', 'max:191'],
            // "Field observations" (optional): what the person saw, to help the expert review it.
            'notes' => ['nullable', 'string', 'max:5000'],
            'genera' => ['nullable', 'array'],
            'genera.*' => ['string', 'max:100'],
        ]);

        $features = collect($data['features'])->map(function ($feature) use ($data) {
            return [
                'type' => $feature['type'],
                'coords' => $feature['coords'],
                'genera' => $feature['genera'] ?? $data['genera'] ?? [],
            ];
        })->values()->all();
        self::assertFeaturesHaveGenera($features);
        $features = $boundaryResolver->resolveFeatures($features);

        $delineation = Delineation::create([
            'user_id' => $request->user()->id,
            'name' => $data['name'] ?? 'Saved delineation',
            'notes' => $data['notes'] ?? null,
            'features' => $features,
        ]);

        UserActivity::recordDelineationSubmitted($delineation);

        User::where('role', 'expert')
            ->get()
            ->each(fn ($expert) => $expert->notify(new DelineationSubmittedForReview($delineation)));

        return response()->json([
            'message' => 'Delineation saved and submitted for expert review.',
            'delineation' => $delineation,
        ]);
    }

    public function reviseRejectedDelineation(
        Request $request,
        Delineation $delineation,
        BoundaryResolver $boundaryResolver,
    ) {
        abort_unless((int) $delineation->user_id === (int) $request->user()->id, 403);
        abort_unless($delineation->is_rejected && ! $delineation->is_approved, 409, 'Only rejected delineations can be revised.');

        $data = $request->validate([
            'features' => ['required', 'array', 'min:1', 'max:20'],
            'features.*.type' => ['required', 'string', 'in:point,line,area'],
            'features.*.coords' => ['required', 'array', 'min:1', 'max:10000'],
            'features.*.genera' => ['nullable', 'array'],
            'features.*.genera.*' => ['string', 'max:100'],
            'name' => ['required', 'string', 'max:191'],
            // "Field observations" (optional): what the person saw, to help the expert review it.
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $features = collect($data['features'])->map(fn (array $feature) => [
            'type' => $feature['type'],
            'coords' => $feature['coords'],
            'genera' => $feature['genera'] ?? [],
        ])->values()->all();
        $features = $boundaryResolver->resolveFeatures($features);
        $delineationId = $delineation->id;

        DB::transaction(function () use ($request, $delineationId, $data, $features, &$delineation): void {
            $delineation = Delineation::query()->lockForUpdate()->findOrFail($delineationId);
            abort_unless((int) $delineation->user_id === (int) $request->user()->id, 403);
            abort_unless($delineation->is_rejected && ! $delineation->is_approved, 409, 'Only rejected delineations can be revised.');

            $delineation->revisions()->create([
                'revised_by' => $request->user()->id,
                'version' => ((int) $delineation->revisions()->max('version')) + 1,
                'snapshot' => [
                    'name' => $delineation->name,
                    'notes' => $delineation->notes,
                    'features' => $delineation->features,
                    'is_approved' => $delineation->is_approved,
                    'approved_at' => $delineation->approved_at,
                    'approved_by' => $delineation->approved_by,
                    'is_rejected' => $delineation->is_rejected,
                    'rejected_at' => $delineation->rejected_at,
                    'rejected_by' => $delineation->rejected_by,
                    'rejection_notes' => $delineation->rejection_notes,
                    'planting_recommendation' => $delineation->planting_recommendation,
                ],
            ]);

            $delineation->update([
                'name' => $data['name'],
                'notes' => $data['notes'] ?? null,
                'features' => $features,
                'is_approved' => false,
                'approved_at' => null,
                'approved_by' => null,
                'is_rejected' => false,
                'rejected_at' => null,
                'rejected_by' => null,
                'rejection_notes' => null,
                'planting_recommendation' => null,
            ]);
        });

        $delineation->load('user');
        UserActivity::recordDelineationResubmitted($delineation);

        User::where('role', 'expert')
            ->get()
            ->each(fn ($expert) => $expert->notify(new DelineationSubmittedForReview($delineation, true)));

        return response()->json([
            'message' => 'Revised delineation submitted for expert review.',
            'delineation' => $delineation,
        ]);
    }

    /**
     * Who may adjust the boundary of an existing saved delineation (in place, no new record).
     * Experts: their own records and any resident (end_user) record, regardless of review status.
     * Residents: their own records that are still pending review (rejected ones use the revision flow).
     */
    private function userCanEditDelineationBoundary(User $user, Delineation $delineation): bool
    {
        if ($user->isExpert()) {
            return (int) $delineation->user_id === (int) $user->id
                || $delineation->user?->role === 'end_user';
        }

        return (int) $delineation->user_id === (int) $user->id
            && ! $delineation->is_approved
            && ! $delineation->is_rejected;
    }

    private static function isLatLngPair(mixed $pair): bool
    {
        return is_array($pair)
            && count($pair) >= 2
            && is_numeric($pair[0] ?? null)
            && is_numeric($pair[1] ?? null)
            && abs((float) $pair[0]) <= 90
            && abs((float) $pair[1]) <= 180;
    }

    /**
     * Update the geometry of an existing delineation in place.
     * Keeps the original delineator (user_id), name, notes and review status; the previous state is
     * stored in delineation_revisions with `revised_by` = the editor.
     */
    public function updateDelineationBoundary(
        Request $request,
        Delineation $delineation,
        BoundaryResolver $boundaryResolver,
        DelineationObservationRecorder $observationRecorder,
    ) {
        $user = $request->user();
        $delineation->loadMissing('user:id,name,role');
        abort_unless($this->userCanEditDelineationBoundary($user, $delineation), 403, 'You are not allowed to edit this delineation.');

        $data = $request->validate([
            'features' => ['required', 'array', 'min:1', 'max:20'],
            'features.*.type' => ['required', 'string', 'in:point,line,area'],
            'features.*.coords' => ['required', 'array', 'min:1', 'max:10000'],
            'features.*.genera' => ['nullable', 'array'],
            'features.*.genera.*' => ['string', 'max:100'],
            // Edit Delineation also saves the field observations (the genus travels with each shape above). Left out =
            // unchanged; sent empty = cleared (they are optional).
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
            // Experts say whether the edit fixes the drawing or records a real change in the mangroves.
            'record_as' => ['nullable', 'string', 'in:correction,observation'],
            // The app clock is UTC; "today" is judged in local (Philippine) time like the date picker.
            'observation_date' => ['exclude_unless:record_as,observation', 'required', 'date', 'after_or_equal:2000-01-01', 'before_or_equal:'.now(DelineationAnnualObservation::LOCAL_TIMEZONE)->toDateString()],
            'observation_source' => ['exclude_unless:record_as,observation', 'required', 'string', 'in:'.implode(',', array_keys(DelineationAnnualObservation::SOURCES))],
        ], [
            'observation_date.required' => 'Enter the date the change was observed.',
            'observation_date.before_or_equal' => 'The observation date cannot be in the future.',
            'observation_date.after_or_equal' => 'The observation date must be in 2000 or later.',
            'observation_source.required' => 'Choose where the change was observed.',
            'observation_source.in' => 'Choose where the change was observed.',
        ]);

        $recordsObservation = ($data['record_as'] ?? 'correction') === 'observation';
        if ($recordsObservation) {
            abort_unless($user->isExpert(), 403, 'Only experts can record observed changes.');
            if ($delineation->is_rejected) {
                throw ValidationException::withMessages([
                    'record_as' => 'Rejected delineations cannot have observed changes. Save it as a correction instead.',
                ]);
            }
        }

        $features = [];
        foreach ($data['features'] as $index => $feature) {
            $coords = $feature['coords'];
            if ($feature['type'] === 'point') {
                $valid = self::isLatLngPair($coords);
                $coords = $valid ? [(float) $coords[0], (float) $coords[1]] : $coords;
            } else {
                $valid = collect($coords)->every(fn ($pair) => self::isLatLngPair($pair));
                if ($valid) {
                    $coords = collect($coords)->map(fn ($pair) => [(float) $pair[0], (float) $pair[1]])->values()->all();
                    $distinct = collect($coords)->map(fn ($pair) => $pair[0].','.$pair[1])->unique()->count();
                    $valid = $distinct >= ($feature['type'] === 'area' ? 3 : 2);
                }
            }

            if (! $valid) {
                return response()->json([
                    'message' => $feature['type'] === 'area'
                        ? 'A polygon boundary needs at least 3 distinct points.'
                        : 'The edited boundary contains invalid coordinates.',
                    'errors' => ["features.$index.coords" => ['Invalid coordinates.']],
                ], 422);
            }

            $features[] = [
                'type' => $feature['type'],
                'coords' => $coords,
                'genera' => $feature['genera'] ?? [],
            ];
        }

        $features = $boundaryResolver->resolveFeatures($features);
        $delineationId = $delineation->id;

        if ($recordsObservation && DelineationObservationRecorder::areaHectares($features) <= 0) {
            throw ValidationException::withMessages([
                'record_as' => 'An observed change needs at least one area shape so its hectares can be measured.',
            ]);
        }

        $observation = null;
        DB::transaction(function () use ($user, $delineationId, $features, $recordsObservation, $data, $observationRecorder, &$delineation, &$observation): void {
            $delineation = Delineation::query()->lockForUpdate()->findOrFail($delineationId);
            $delineation->loadMissing('user:id,name,role');
            abort_unless($this->userCanEditDelineationBoundary($user, $delineation), 403, 'You are not allowed to edit this delineation.');

            $delineation->revisions()->create([
                'revised_by' => $user->id,
                'version' => ((int) $delineation->revisions()->max('version')) + 1,
                'snapshot' => [
                    'type' => 'boundary_edit',
                    'name' => $delineation->name,
                    'notes' => $delineation->notes,
                    'features' => $delineation->features,
                    'is_approved' => $delineation->is_approved,
                    'is_rejected' => $delineation->is_rejected,
                ],
            ]);

            $previousFeatures = $delineation->features ?? [];

            // The shapes (with their genera) and, when sent, the notes change; owner, name and review status are
            // preserved. The previous notes are in the revision snapshot above.
            $changes = ['features' => $features];
            if (array_key_exists('notes', $data)) {
                $changes['notes'] = trim((string) $data['notes']) ?: null;
            }
            $delineation->update($changes);

            if ($recordsObservation) {
                $observation = $observationRecorder->record(
                    $delineation,
                    $previousFeatures,
                    $features,
                    Carbon::parse($data['observation_date']),
                    DelineationAnnualObservation::SOURCES[$data['observation_source']],
                    $user,
                );
            }
        });

        $delineation->load(['user:id,name,role', 'approvedBy:id,name', 'latestRevision.reviser:id,name']);

        return response()->json([
            'message' => $observation
                ? "Boundary updated and recorded as the {$observation->year} observation ("
                    .number_format($observation->coverage_area_ha, 2).' ha).'
                : 'Delineation updated.',
            'delineation' => $this->delineationPayloadForMap($delineation),
            'observation_year' => $observation?->year,
        ]);
    }

    public function previewDelineationLocation(Request $request, BoundaryResolver $boundaryResolver)
    {
        $data = $request->validate([
            'feature.type' => ['required', 'string', 'in:point,line,area'],
            'feature.coords' => ['required', 'array', 'min:1', 'max:10000'],
        ]);

        $feature = $boundaryResolver->resolveFeatures([[
            'type' => $data['feature']['type'],
            'coords' => $data['feature']['coords'],
        ]])[0];

        return response()->json(['feature' => $feature]);
    }

    public function destroyDelineation(Request $request, Delineation $delineation)
    {
        if ($delineation->user_id !== $request->user()->id) {
            abort(403);
        }

        if ($delineation->is_approved) {
            return response()->json([
                'message' => 'Approved delineations cannot be deleted.',
            ], 422);
        }

        $name = $delineation->name ?: 'Delineation #'.$delineation->id;
        $status = $delineation->is_rejected ? 'rejected' : 'pending';
        $rejectedBy = $delineation->rejected_by;

        $delineation->delete();

        DelineationWithdrawn::notifyExperts($name, $status, $rejectedBy, $request->user()->name);

        return response()->json([
            'message' => 'Delineation deleted.',
        ]);
    }
}
