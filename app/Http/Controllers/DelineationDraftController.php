<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * The Delineate page's draft: the areas drawn but not saved yet, with their genera and field observations.
 * It belongs to one login: it is stored in the cache under that login session's id, so a new login (new
 * session id) never sees it, signing out deletes it (forgetForSession, from the Logout listener in
 * AppServiceProvider), and an expired session can no longer reach it. workspace-scripts saves it a few
 * seconds after each change.
 *
 * Not in the session payload itself: every request saves the whole session at its end, so a request that
 * started before a draft save (the 20 s notification poll, say) would write the old copy back over it.
 */
class DelineationDraftController extends Controller
{
    /** Largest draft kept, as JSON (AI-detected areas can have thousands of points). */
    public const MAX_BYTES = 2_000_000;

    /** The browser keeps MAX_FEATURES_PER_DELINEATION (20) per delineation; a little room above it. */
    public const MAX_FEATURES = 40;

    /** Upper bound only; signing out or the session ending makes the draft unreachable long before. */
    public const TTL_DAYS = 7;

    private static function cacheKey(Request $request, int|string|null $userId = null): ?string
    {
        $userId ??= $request->user()?->getAuthIdentifier();
        if (! $request->hasSession() || $userId === null) {
            return null;
        }

        // Hashed so the cache table never holds a usable session id.
        return 'delineation-draft:'.hash('sha256', $request->session()->getId().'|'.$userId);
    }

    public static function current(Request $request): ?array
    {
        $key = self::cacheKey($request);
        $draft = $key ? Cache::get($key) : null;

        return is_array($draft) && ! empty($draft['features']) ? $draft : null;
    }

    /** Called on logout (with the user signing out), before the session is invalidated. */
    public static function forgetForSession(Request $request, int|string|null $userId = null): void
    {
        if ($key = self::cacheKey($request, $userId)) {
            Cache::forget($key);
        }
    }

    public function show(Request $request): JsonResponse
    {
        $draft = self::current($request);

        return response()->json([
            'draft' => $draft ? [
                'features' => $draft['features'],
                'saved_at' => $draft['saved_at'],
            ] : null,
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $request->validate([
            'features' => ['required', 'array', 'min:1', 'max:'.self::MAX_FEATURES],
            'features.*' => ['array'],
            'features.*.type' => ['required', 'string', 'in:point,line,area'],
            'features.*.coords' => ['required', 'array'],
            'features.*.notes' => ['nullable', 'string', 'max:5000'],
        ]);

        // Whole shapes as the browser keeps them (genera, notes, source, location...), only ever read back by it.
        $features = array_values($request->input('features'));
        if (strlen(json_encode($features)) > self::MAX_BYTES) {
            return response()->json(['message' => 'This drawing is too large to keep as a draft. Save it to keep it.'], 413);
        }

        $savedAt = now()->toIso8601String();
        Cache::put(self::cacheKey($request), [
            'features' => $features,
            'saved_at' => $savedAt,
        ], now()->addDays(self::TTL_DAYS));

        return response()->json(['saved_at' => $savedAt]);
    }

    public function destroy(Request $request): JsonResponse
    {
        self::forgetForSession($request);

        return response()->json(['deleted' => true]);
    }
}
