<?php

namespace App\Services;

use App\Models\DelineationAnnualObservation;
use App\Models\DelineationPhoto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Turns an uploaded field photo into the stored copy and thumbnail of a DelineationPhoto. The EXIF data is
 * read for the GPS position, the time it was taken and the orientation, then dropped: GD re-encodes the
 * pixels only, so the stored files carry no camera details or other metadata.
 */
class FieldPhotoProcessor
{
    public const MAX_PIXELS = 50_000_000;

    /**
     * @return array{path: string, thumb_path: string, width: int, height: int, latitude: float|null,
     *     longitude: float|null, taken_at: Carbon|null}
     */
    public function store(UploadedFile $file, int $delineationId): array
    {
        $source = $file->getRealPath();
        $exif = $this->exif($source);
        $image = $this->load($source);
        $image = $this->orient($image, (int) ($exif['Orientation'] ?? 1));

        $directory = DelineationPhoto::directoryFor($delineationId);
        $name = Str::uuid()->toString();
        $photo = $this->resized($image, DelineationPhoto::MAX_SIDE);
        $thumb = $this->resized($image, DelineationPhoto::THUMB_SIDE);
        $width = imagesx($photo);
        $height = imagesy($photo);

        $disk = Storage::disk('local');
        $path = "{$directory}/{$name}.jpg";
        $thumbPath = "{$directory}/{$name}_thumb.jpg";
        $disk->put($path, $this->jpeg($photo, 82));
        $disk->put($thumbPath, $this->jpeg($thumb, 76));

        $gps = $this->gps($exif);

        return [
            'path' => $path,
            'thumb_path' => $thumbPath,
            'width' => $width,
            'height' => $height,
            'latitude' => $gps[0] ?? null,
            'longitude' => $gps[1] ?? null,
            'taken_at' => $this->takenAt($exif),
        ];
    }

    /** All EXIF tags (flattened), or []: damaged or missing EXIF is not an error. */
    private function exif(string $path): array
    {
        if (! function_exists('exif_read_data')) {
            return [];
        }
        set_error_handler(fn () => true);
        try {
            $data = exif_read_data($path);
        } catch (\Throwable) {
            $data = false;
        } finally {
            restore_error_handler();
        }

        return is_array($data) ? $data : [];
    }

    /** @return array{0: float, 1: float}|null [lat, lng] */
    private function gps(array $exif): ?array
    {
        if (! isset($exif['GPSLatitude'], $exif['GPSLongitude']) || ! is_array($exif['GPSLatitude']) || ! is_array($exif['GPSLongitude'])) {
            return null;
        }
        $degrees = function (array $parts): float {
            $value = 0.0;
            foreach (array_values($parts) as $i => $part) {
                [$top, $bottom] = array_pad(explode('/', (string) $part), 2, '1');
                $value += ((float) $bottom ? (float) $top / (float) $bottom : 0) / (60 ** $i);
            }

            return $value;
        };
        $lat = $degrees($exif['GPSLatitude']) * (strtoupper((string) ($exif['GPSLatitudeRef'] ?? 'N')) === 'S' ? -1 : 1);
        $lng = $degrees($exif['GPSLongitude']) * (strtoupper((string) ($exif['GPSLongitudeRef'] ?? 'E')) === 'W' ? -1 : 1);
        // 0,0 is what some cameras write without a fix.
        if (abs($lat) > 90 || abs($lng) > 180 || (abs($lat) < 1e-6 && abs($lng) < 1e-6)) {
            return null;
        }

        return [round($lat, 7), round($lng, 7)];
    }

    /** DateTimeOriginal is the camera's local time without a zone: read as Philippine time. */
    private function takenAt(array $exif): ?Carbon
    {
        $value = $exif['DateTimeOriginal'] ?? $exif['DateTime'] ?? null;
        if (! is_string($value) || ! preg_match('/^\d{4}:\d{2}:\d{2} \d{2}:\d{2}:\d{2}/', $value)) {
            return null;
        }
        try {
            $taken = Carbon::createFromFormat('Y:m:d H:i:s', substr($value, 0, 19), DelineationAnnualObservation::LOCAL_TIMEZONE);
        } catch (\Throwable) {
            return null;
        }
        if (! $taken || $taken->year < 1990 || $taken->isAfter(now()->addDay())) {
            return null;
        }

        return $taken->utc();
    }

    private function load(string $path): \GdImage
    {
        // GD holds about 5 bytes a pixel: refuse pictures it can't open within the PHP memory limit.
        $size = @getimagesize($path);
        if (is_array($size) && $size[0] * $size[1] > self::MAX_PIXELS) {
            throw new RuntimeException('The photo is too large (over 50 megapixels).');
        }
        $data = @file_get_contents($path);
        $image = $data !== false ? @imagecreatefromstring($data) : false;
        if (! $image instanceof \GdImage) {
            throw new RuntimeException('The photo could not be read. Use a JPG, PNG or WebP picture.');
        }

        return $image;
    }

    /** Applies the EXIF orientation, so the stored copy (which has no EXIF) shows the right way up. */
    private function orient(\GdImage $image, int $orientation): \GdImage
    {
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }
        $angle = match ($orientation) {
            3, 4 => 180,
            5, 6 => -90,
            7, 8 => 90,
            default => 0,
        };
        if ($angle !== 0) {
            $rotated = imagerotate($image, $angle, 0);
            if ($rotated instanceof \GdImage) {
                return $rotated;
            }
        }

        return $image;
    }

    private function resized(\GdImage $image, int $maxSide): \GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, $maxSide / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));
        $copy = imagecreatetruecolor($newWidth, $newHeight);
        // Transparent PNG/WebP parts become white, not black.
        imagefill($copy, 0, 0, imagecolorallocate($copy, 255, 255, 255));
        imagecopyresampled($copy, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        return $copy;
    }

    private function jpeg(\GdImage $image, int $quality): string
    {
        ob_start();
        imageinterlace($image, true);
        imagejpeg($image, null, $quality);

        return (string) ob_get_clean();
    }
}
