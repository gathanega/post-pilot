<?php

namespace App\Http\Controllers;

use App\Services\PostRunner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CronController extends Controller
{
    /**
     * Serverless scheduler endpoint invoked by the Vercel Schedule
     * (POST /cron/tick with `Authorization: Bearer <CRON_SECRET>`).
     */
    public function __invoke(Request $request, PostRunner $runner): JsonResponse
    {
        $secret = (string) config('services.cron.secret');
        $provided = (string) $request->bearerToken();

        if ($secret === '' || ! hash_equals($secret, $provided)) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        $deliveries = $runner->dispatchDuePosts();

        return response()->json([
            'ok' => true,
            'deliveries' => $deliveries,
            'ran_at' => now()->toIso8601String(),
        ]);
    }
}
