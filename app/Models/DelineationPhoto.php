<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * A field photo of a delineation: evidence from the ground for the expert review and the area's record.
 * Stored on the private local disk (served by delineations.photos.image), re-encoded without its EXIF data.
 * The location is the photo's GPS, the phone's position when taken (Walk the boundary), or placed on the map by
 * hand (location_source gps / device / manual).
 */
class DelineationPhoto extends Model
{
    /** Photos one delineation can hold. */
    public const MAX_PER_DELINEATION = 30;

    /** Largest side of the stored photo and of its thumbnail, in pixels. */
    public const MAX_SIDE = 1600;

    public const THUMB_SIDE = 360;

    /** Upload limit per photo, in kilobytes (phone photos are 3-12 MB). */
    public const MAX_UPLOAD_KB = 20480;

    /** A photo further than this outside its area's boundary is flagged as "taken outside the area". */
    public const OUTSIDE_TOLERANCE_M = 30;

    public const SOURCE_GPS = 'gps';

    public const SOURCE_MANUAL = 'manual';

    /** The phone's position when it was taken, sent by the page (Walk the boundary) for a photo without GPS. */
    public const SOURCE_DEVICE = 'device';

    protected $fillable = [
        'delineation_id',
        'user_id',
        'path',
        'thumb_path',
        'width',
        'height',
        'latitude',
        'longitude',
        'location_source',
        'taken_at',
        'caption',
    ];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'width' => 'integer',
        'height' => 'integer',
        'taken_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::deleted(function (DelineationPhoto $photo) {
            Storage::disk('local')->delete(array_filter([$photo->path, $photo->thumb_path]));
        });
    }

    /** Folder of a delineation's photos on the local disk. */
    public static function directoryFor(int $delineationId): string
    {
        return 'delineation-photos/'.$delineationId;
    }

    public function delineation(): BelongsTo
    {
        return $this->belongsTo(Delineation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function hasLocation(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }

    /** The uploader, the area's owner and experts may change or delete a photo. */
    public function canBeManagedBy(User $user): bool
    {
        return $user->isExpert()
            || $this->user_id === $user->id
            || $this->delineation?->user_id === $user->id;
    }

    /**
     * Where the photo sits against its area: inside, outside (with the distance to the boundary) or unknown.
     *
     * @param  array<int, array{0: float, 1: float}[]>  $rings  the area's rings as [lat, lng] points
     * @return array{status: string, distance_m: int|null}
     */
    public function placeAgainst(array $rings): array
    {
        if (! $this->hasLocation() || $rings === []) {
            return ['status' => 'unknown', 'distance_m' => null];
        }
        $lat = (float) $this->latitude;
        $lng = (float) $this->longitude;
        foreach ($rings as $ring) {
            if (self::insideRing($lat, $lng, $ring)) {
                return ['status' => 'inside', 'distance_m' => 0];
            }
        }
        $distance = min(array_map(fn ($ring) => self::distanceToRing($lat, $lng, $ring), $rings));

        return [
            'status' => $distance <= self::OUTSIDE_TOLERANCE_M ? 'inside' : 'outside',
            'distance_m' => (int) round($distance),
        ];
    }

    /**
     * The area rings ([lat, lng] points) of a delineation's features: what placeAgainst checks.
     *
     * @return array<int, array{0: float, 1: float}[]>
     */
    public static function ringsFromFeatures(?array $features): array
    {
        $rings = [];
        foreach ($features ?? [] as $feature) {
            if (! is_array($feature) || ($feature['type'] ?? 'area') !== 'area' || ! is_array($feature['coords'] ?? null)) {
                continue;
            }
            $ring = [];
            foreach ($feature['coords'] as $point) {
                if (is_array($point) && count($point) >= 2 && is_numeric($point[0]) && is_numeric($point[1])) {
                    $ring[] = [(float) $point[0], (float) $point[1]];
                }
            }
            if (count($ring) >= 3) {
                $rings[] = $ring;
            }
        }

        return $rings;
    }

    private static function insideRing(float $lat, float $lng, array $ring): bool
    {
        $inside = false;
        $count = count($ring);
        for ($i = 0, $j = $count - 1; $i < $count; $j = $i++) {
            [$yi, $xi] = $ring[$i];
            [$yj, $xj] = $ring[$j];
            if (($yi > $lat) !== ($yj > $lat) && $lng < ($xj - $xi) * ($lat - $yi) / (($yj - $yi) ?: 1e-12) + $xi) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }

    /** Metres from the point to the nearest edge of the ring (local flat projection; fine at area scale). */
    private static function distanceToRing(float $lat, float $lng, array $ring): float
    {
        $mPerLat = 111_320.0;
        $mPerLng = 111_320.0 * cos(deg2rad($lat));
        $best = INF;
        $count = count($ring);
        for ($i = 0, $j = $count - 1; $i < $count; $j = $i++) {
            $ax = ($ring[$j][1] - $lng) * $mPerLng;
            $ay = ($ring[$j][0] - $lat) * $mPerLat;
            $bx = ($ring[$i][1] - $lng) * $mPerLng;
            $by = ($ring[$i][0] - $lat) * $mPerLat;
            $dx = $bx - $ax;
            $dy = $by - $ay;
            $lengthSquared = $dx * $dx + $dy * $dy;
            $t = $lengthSquared > 0 ? max(0, min(1, -($ax * $dx + $ay * $dy) / $lengthSquared)) : 0;
            $best = min($best, hypot($ax + $t * $dx, $ay + $t * $dy));
        }

        return $best;
    }
}
