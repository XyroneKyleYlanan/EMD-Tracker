<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Backup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Online only: Vercel calls this every night with the secret, to make the
 * backup. To anyone else the address doesn't exist.
 */
class NightlyController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $secret = config('backup.secret');
        abort_unless($secret && hash_equals("Bearer {$secret}", (string) $request->header('Authorization')), 404);

        return response()->json(['backup' => basename(Backup::create())]);
    }
}
