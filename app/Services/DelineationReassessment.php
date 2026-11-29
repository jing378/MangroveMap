<?php

namespace App\Services;

use App\Models\Delineation;
use App\Models\DelineationAnnualObservation;
use App\Models\User;
use App\Models\UserActivity;
use App\Notifications\DelineationReassessed;
use Illuminate\Support\Facades\DB;

/**
 * Drone re-surveys of an already mapped area. A survey whose areas overlap approved delineations is offered
 * those as "re-survey of …" in the review editor. Once the re-survey is approved (by an expert, or at once when
 * an expert flew it), its boundary is copied onto that area as the survey year's observation, so the area's
 * "Changes over time" shows the change and the hectares are counted once, on the original area.
 */
class DelineationReassessment
{
    /** Most areas offered as "re-survey of …". */
    public const MAX_CANDIDATES = 5;

    /** Grid samples per side when measuring how much of a survey lies inside an area. */
    private const SAMPLES_PER_SIDE = 60;

    /** Most overlapping delineations listed in a warning. */
    public const MAX_OVERLAPS = 5;

    /** Smaller shared areas are left out (500 m²): neighbouring outlines drawn by hand often touch a little. */
    public const MIN_OVERLAP_HA = 0.05;

    /** @var array<int, array<string, mixed>>|null see overlapPool */
    private ?array $overlapPool = null;

    public function __construct(private DelineationObservationRecorder $observations) {}

    /**
     * Approved areas the survey's areas overlap, most overlap first.
     *
     * @param  array<int, array{type?: string, coords: array}>  $areas  survey areas, coords in [lat, lng]
     * @return array<int, array{id: int, name: string, location: ?string, area_ha: float, overlap_percent: float, mapped_by: ?string, approved_year: ?int}>
     */
    public function candidatesFor(array $areas): array
    {
        $surveyRings = self::rings($areas);
        if ($surveyRings === []) {
            return [];
        }
        $surveyBox = self::boundingBox($surveyRings);

        return Delineation::approved()
            ->where('is_rejected', false)
            ->whereNull('reassesses_delineation_id')
            ->with('user:id,name')
            ->get(['id', 'user_id', 'name', 'features', 'approved_at', 'created_at'])
            ->map(function (Delineation $delineation) use ($surveyRings, $surveyBox) {
                $rings = self::rings($delineation->features ?? []);
                if ($rings === [] || ! self::boxesOverlap($surveyBox, self::boundingBox($rings))) {
                    return null;
                }
                // Shared inside (the grid), or touching where the grid is too coarse to see it. The grid is what
                // catches the same area surveyed again: identical outlines share every edge, so no corner lies
                // strictly inside the other and no edge properly crosses one.
                $share = self::shareInside($surveyRings, $rings);
                if ($share <= 0 && ! self::ringsIntersect($surveyRings, $rings)) {
                    return null;
                }

                $features = $delineation->features ?? [];

                return [
                    'id' => $delineation->id,
                    'name' => $delineation->name ?: "Delineation {$delineation->id}",
                    'location' => implode('; ', ApprovedCoverageStats::barangayNames($features)) ?: null,
                    'area_ha' => round(ApprovedCoverageStats::areaHectares($features), 2),
                    'overlap_percent' => round($share * 100, 1),
                    'mapped_by' => $delineation->user?->name,
                    'approved_year' => ($delineation->approved_at ?? $delineation->created_at)?->year,
                ];
            })
            ->filter()
            ->sortByDesc('overlap_percent')
            ->take(self::MAX_CANDIDATES)
            ->values()
            ->all();
    }

    /**
     * Pending delineations (not reviewed yet) the areas overlap, so a drone survey over areas someone already
     * drew is caught before both are approved and the hectares counted twice. Re-surveys can only target approved
     * areas (candidatesFor), so these are offered nothing but a warning. Experts see every resident's; others
     * only their own.
     *
     * @param  array<int, array{type?: string, coords: array}>  $areas  coords in [lat, lng]
     * @param  array<int, int>  $excludeIds  e.g. the survey's own submitted delineation
     * @return array<int, array<string, mixed>> see overlapRows
     */
    public function pendingOverlapsFor(array $areas, User $viewer, array $excludeIds = []): array
    {
        return $this->overlapRows($areas, $viewer, fn (Delineation $other) => ! $other->is_approved
            && ! in_array($other->id, $excludeIds, true));
    }

    /**
     * Other delineations (pending or approved) a pending delineation overlaps, for the expert's review panel.
     * Its own re-survey link is left out: that overlap is intended.
     *
     * @return array<int, array<string, mixed>> see overlapRows
     */
    public function overlapsOf(Delineation $delineation, User $viewer): array
    {
        return $this->overlapRows($delineation->features ?? [], $viewer, fn (Delineation $other) => $other->id !== $delineation->id
            && $other->id !== $delineation->reassesses_delineation_id
            && $other->reassesses_delineation_id !== $delineation->id);
    }

    /**
     * Non-rejected delineations (applied re-surveys left out, as on the map) that share at least
     * MIN_OVERLAP_HA with the areas, biggest overlap first.
     *
     * @param  callable(Delineation): bool  $accept
     * @return array<int, array{id: int, name: string, location: ?string, area_ha: float, overlap_ha: float, overlap_percent: float, status: string, source: string, mapped_by: ?string, own: bool}>
     */
    private function overlapRows(array $areas, User $viewer, callable $accept): array
    {
        $rings = self::rings($areas);
        if ($rings === []) {
            return [];
        }
        $box = self::boundingBox($rings);

        return collect($this->overlapPool())
            ->filter(fn (array $entry) => self::boxesOverlap($box, $entry['box'])
                && $accept($entry['model'])
                && self::visibleTo($entry['model'], $viewer))
            ->map(function (array $entry) use ($rings, $viewer) {
                /** @var Delineation $other */
                $other = $entry['model'];
                $share = self::shareInside($entry['rings'], $rings); // of the other area, inside these areas
                $overlapHa = $share * $entry['area_ha'];
                if ($overlapHa < self::MIN_OVERLAP_HA) {
                    return null;
                }

                return [
                    'id' => $other->id,
                    'name' => $other->name ?: "Delineation {$other->id}",
                    'location' => implode('; ', ApprovedCoverageStats::barangayNames($other->features ?? [])) ?: null,
                    'area_ha' => round($entry['area_ha'], 2),
                    'overlap_ha' => round($overlapHa, 2),
                    'overlap_percent' => round($share * 100, 1),
                    'status' => $other->is_approved ? 'approved' : 'pending',
                    'source' => $other->sourceLabel(),
                    'mapped_by' => $other->user?->name,
                    'own' => $other->user_id === $viewer->id,
                ];
            })
            ->filter()
            ->sortByDesc('overlap_ha')
            ->take(self::MAX_OVERLAPS)
            ->values()
            ->all();
    }

    /** Approved areas anyone may see; pending ones only their owner and experts (residents' and their own). */
    private static function visibleTo(Delineation $delineation, User $viewer): bool
    {
        if ($delineation->is_approved || $delineation->user_id === $viewer->id) {
            return true;
        }

        return $viewer->isExpert() && $delineation->user?->role === User::ROLE_RESIDENT;
    }

    /**
     * Every non-rejected delineation with its rings, box and hectares, loaded once per instance: the map payload
     * asks for each pending delineation it sends.
     *
     * @return array<int, array{model: Delineation, rings: array, box: array, area_ha: float}>
     */
    private function overlapPool(): array
    {
        return $this->overlapPool ??= Delineation::query()
            ->where('is_rejected', false)
            ->withoutAppliedReassessments()
            ->with('user:id,name,role')
            ->get(['id', 'user_id', 'name', 'features', 'source', 'drone_imagery_layer_id', 'reassesses_delineation_id', 'is_approved', 'is_rejected'])
            ->map(function (Delineation $delineation) {
                $rings = self::rings($delineation->features ?? []);

                return $rings === [] ? null : [
                    'model' => $delineation,
                    'rings' => $rings,
                    'box' => self::boundingBox($rings),
                    'area_ha' => ApprovedCoverageStats::areaHectares($delineation->features ?? []),
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Copy an approved re-survey's boundary onto the area it reassesses. Returns that area, or null when there is
     * nothing to apply. When the area is gone or no longer approved, the survey stands as an area of its own.
     */
    public function apply(Delineation $survey, User $approver): ?Delineation
    {
        if (! $survey->isAppliedReassessment()) {
            return null;
        }

        $previousHa = 0.0;
        $target = DB::transaction(function () use ($survey, $approver, &$previousHa) {
            $target = Delineation::query()->lockForUpdate()->find($survey->reassesses_delineation_id);
            if ($target === null || ! $target->is_approved || $target->is_rejected || $target->reassesses_delineation_id !== null) {
                $survey->update(['reassesses_delineation_id' => null]);

                return null;
            }

            $previous = $target->features ?? [];
            $previousHa = ApprovedCoverageStats::areaHectares($previous);
            $features = $survey->features ?? [];
            $target->recordRevision($approver, 'reassessment');
            $this->observations->record(
                $target,
                $previous,
                $features,
                ($survey->created_at ?? now())->copy()->timezone(DelineationAnnualObservation::LOCAL_TIMEZONE),
                DelineationAnnualObservation::SOURCES['drone_imagery'],
                $approver,
            );
            // Only the boundary: the area keeps its name, notes, owner and review.
            $target->update(['features' => $features]);

            return $target;
        });

        if ($target !== null) {
            $this->notifyOwner($target, $survey, $approver, $previousHa);
            UserActivity::record(
                $approver,
                'Updated "'.($target->name ?: "Delineation {$target->id}").'" from drone re-survey: '.($survey->name ?: "Delineation {$survey->id}"),
                'Expert Review',
                'approved',
                $target,
            );
        }

        return $target;
    }

    /**
     * Tell the area's owner, unless they flew the re-survey or approved it themselves. A failed send never
     * undoes the update.
     */
    private function notifyOwner(Delineation $area, Delineation $survey, User $approver, float $previousHa): void
    {
        $owner = $area->user;
        if ($owner === null || $owner->id === $survey->user_id || $owner->id === $approver->id) {
            return;
        }

        try {
            $owner->notify(new DelineationReassessed(
                $area,
                $survey->user?->name,
                ($survey->created_at ?? now())->copy()->timezone(DelineationAnnualObservation::LOCAL_TIMEZONE)->year,
                $previousHa,
                ApprovedCoverageStats::areaHectares($area->features ?? []),
            ));
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Closed rings of the area features, as [lat, lng] float pairs.
     *
     * @return array<int, array<int, array{0: float, 1: float}>>
     */
    private static function rings(array $features): array
    {
        $rings = [];
        foreach ($features as $feature) {
            if (! is_array($feature) || ($feature['type'] ?? 'area') !== 'area' || ! is_array($feature['coords'] ?? null)) {
                continue;
            }
            $ring = [];
            foreach ($feature['coords'] as $point) {
                if (is_array($point) && is_numeric($point[0] ?? null) && is_numeric($point[1] ?? null)) {
                    $ring[] = [(float) $point[0], (float) $point[1]];
                }
            }
            if (count($ring) >= 3) {
                $rings[] = $ring;
            }
        }

        return $rings;
    }

    /** @return array{0: float, 1: float, 2: float, 3: float} min lat, min lng, max lat, max lng */
    private static function boundingBox(array $rings): array
    {
        $points = array_merge(...$rings);
        $lats = array_column($points, 0);
        $lngs = array_column($points, 1);

        return [min($lats), min($lngs), max($lats), max($lngs)];
    }

    private static function boxesOverlap(array $a, array $b): bool
    {
        return $a[0] <= $b[2] && $b[0] <= $a[2] && $a[1] <= $b[3] && $b[1] <= $a[3];
    }

    /** Any area of one set touches any area of the other (a corner inside, or crossing edges). */
    private static function ringsIntersect(array $a, array $b): bool
    {
        foreach ($a as $ringA) {
            foreach ($b as $ringB) {
                if (! self::boxesOverlap(self::boundingBox([$ringA]), self::boundingBox([$ringB]))) {
                    continue;
                }
                if (self::insideRing($ringA[0], $ringB) || self::insideRing($ringB[0], $ringA)) {
                    return true;
                }
                for ($i = 0, $n = count($ringA); $i < $n; $i++) {
                    for ($j = 0, $m = count($ringB); $j < $m; $j++) {
                        if (self::segmentsCross($ringA[$i], $ringA[($i + 1) % $n], $ringB[$j], $ringB[($j + 1) % $m])) {
                            return true;
                        }
                    }
                }
            }
        }

        return false;
    }

    /** Share (0–1) of the survey's area that lies inside the other areas, from a grid of samples. */
    private static function shareInside(array $surveyRings, array $rings): float
    {
        [$south, $west, $north, $east] = self::boundingBox($surveyRings);
        $inSurvey = 0;
        $inBoth = 0;
        for ($row = 0; $row < self::SAMPLES_PER_SIDE; $row++) {
            $lat = $south + ($north - $south) * ($row + 0.5) / self::SAMPLES_PER_SIDE;
            for ($col = 0; $col < self::SAMPLES_PER_SIDE; $col++) {
                $point = [$lat, $west + ($east - $west) * ($col + 0.5) / self::SAMPLES_PER_SIDE];
                if (! self::insideAny($point, $surveyRings)) {
                    continue;
                }
                $inSurvey++;
                if (self::insideAny($point, $rings)) {
                    $inBoth++;
                }
            }
        }

        return $inSurvey > 0 ? $inBoth / $inSurvey : 0.0;
    }

    private static function insideAny(array $point, array $rings): bool
    {
        foreach ($rings as $ring) {
            if (self::insideRing($point, $ring)) {
                return true;
            }
        }

        return false;
    }

    /** Ray casting (even-odd), in plain lat/lng: fine at the size of a mangrove area. */
    private static function insideRing(array $point, array $ring): bool
    {
        [$y, $x] = $point;
        $inside = false;
        for ($i = 0, $j = count($ring) - 1, $n = count($ring); $i < $n; $j = $i++) {
            [$yi, $xi] = $ring[$i];
            [$yj, $xj] = $ring[$j];
            if (($yi > $y) !== ($yj > $y) && $x < ($xj - $xi) * ($y - $yi) / ($yj - $yi) + $xi) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }

    private static function segmentsCross(array $p1, array $p2, array $q1, array $q2): bool
    {
        $d1 = self::orientation($q1, $q2, $p1);
        $d2 = self::orientation($q1, $q2, $p2);
        $d3 = self::orientation($p1, $p2, $q1);
        $d4 = self::orientation($p1, $p2, $q2);

        return (($d1 > 0 && $d2 < 0) || ($d1 < 0 && $d2 > 0))
            && (($d3 > 0 && $d4 < 0) || ($d3 < 0 && $d4 > 0));
    }

    private static function orientation(array $a, array $b, array $c): float
    {
        return ($b[1] - $a[1]) * ($c[0] - $a[0]) - ($b[0] - $a[0]) * ($c[1] - $a[1]);
    }
}
