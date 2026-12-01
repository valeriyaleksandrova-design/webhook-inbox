<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * A deliberately unreliable receiver for demos: it answers 503 for the first
 * {failTimes} deliveries of each event, then 200. Point an endpoint's
 * forward_url at /mock/flaky/2 to watch retries and backoff happen.
 */
class MockReceiverController extends Controller
{
    public function __invoke(Request $request, int $failTimes = 0): JsonResponse
    {
        $key = 'mock-flaky:'.($request->header('Idempotency-Key') ?? sha1($request->getContent()));
        Cache::add($key, 0, now()->addHour());
        $seen = (int) Cache::increment($key);

        if ($seen <= $failTimes) {
            return response()->json(['ok' => false, 'seen' => $seen], 503);
        }

        return response()->json(['ok' => true, 'seen' => $seen]);
    }
}
