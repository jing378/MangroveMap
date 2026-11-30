<?php

namespace App\Support;

use App\Exceptions\ProcessingStopped;
use Illuminate\Support\Facades\Cache;

/**
 * "Stop processing" for the drone imagery worker's jobs (drone surveys, Tile Explorer).
 *
 * The page asks for a stop with request(key); the job that works on that key (begin(key) … end()) notices it in
 * check(), which GdalCommandRunner and MangroveSegmentationService call about every 0.3 s while a command
 * runs: they kill the command (and its children) and throw ProcessingStopped, which the job handles like a
 * failure with its own clean-up. A job that has not started yet sees the request in begin() and does nothing.
 *
 * isRunning(key) tells the controller whether a worker is on it right now (a heartbeat in the cache, refreshed
 * by check()); when not, the controller finishes the stop itself. Both sides share the app cache (database).
 */
class ProcessingStop
{
    private const RUNNING_TTL = 180; // seconds; check() refreshes it while commands run

    private const HEARTBEAT_EVERY = 20;

    private const REQUEST_TTL = 21600; // a queued job may start hours later

    private static ?string $current = null;

    private static float $lastBeat = 0;

    public static function droneKey(int $layerId): string
    {
        return "drone-layer:{$layerId}";
    }

    public static function tilesKey(int $tileSetId): string
    {
        return "tile-set:{$tileSetId}";
    }

    public static function request(string $key): void
    {
        Cache::put(self::stopKey($key), true, self::REQUEST_TTL);
    }

    public static function requested(string $key): bool
    {
        return Cache::has(self::stopKey($key));
    }

    public static function isRunning(string $key): bool
    {
        return Cache::has(self::runningKey($key));
    }

    /**
     * The job starts on $key. False (and the request cleared) when a stop was asked for while it waited in the
     * queue: the job then returns without doing anything.
     */
    public static function begin(string $key): bool
    {
        if (self::requested($key)) {
            Cache::forget(self::stopKey($key));

            return false;
        }

        self::$current = $key;
        self::$lastBeat = microtime(true);
        Cache::put(self::runningKey($key), true, self::RUNNING_TTL);

        return true;
    }

    /** The job is done (finished, failed or stopped): no longer running, and any stop request is used up. */
    public static function end(): void
    {
        if (self::$current === null) {
            return;
        }

        Cache::forget(self::runningKey(self::$current));
        Cache::forget(self::stopKey(self::$current));
        self::$current = null;
    }

    /** Throws ProcessingStopped when the current job was asked to stop; also keeps its heartbeat fresh. */
    public static function check(): void
    {
        if (self::$current === null) {
            return;
        }

        if (microtime(true) - self::$lastBeat >= self::HEARTBEAT_EVERY) {
            self::$lastBeat = microtime(true);
            Cache::put(self::runningKey(self::$current), true, self::RUNNING_TTL);
        }

        if (self::requested(self::$current)) {
            throw new ProcessingStopped;
        }
    }

    private static function stopKey(string $key): string
    {
        return "processing-stop:{$key}:requested";
    }

    private static function runningKey(string $key): string
    {
        return "processing-stop:{$key}:running";
    }
}
