<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

/**
 * Release identity of the running image, for monitoring (Jarvis catalog).
 * Public by design: no secrets, no session, no database access.
 */
class VersionController
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'release' => config('app.release'),
            'commit' => config('app.commit'),
            'built_at' => config('app.built_at'),
        ])->header('Cache-Control', 'no-store');
    }
}
