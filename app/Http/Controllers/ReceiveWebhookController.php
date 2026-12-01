<?php

namespace App\Http\Controllers;

use App\Models\Endpoint;
use App\Support\Inbox;
use App\Support\Signature;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReceiveWebhookController extends Controller
{
    public function __invoke(Request $request, Endpoint $endpoint): JsonResponse
    {
        $rawBody = $request->getContent();

        if ($endpoint->signing_secret
            && ! Signature::isValid($rawBody, $endpoint->signing_secret, $request->header('X-Signature'))) {
            return response()->json(['status' => 'invalid_signature'], 401);
        }

        $headers = collect($request->headers->all())
            ->map(fn (array $values) => $values[0] ?? null)
            ->all();

        [$event, $duplicate] = Inbox::ingest($endpoint, $headers, $rawBody);

        // A duplicate still gets a 2xx: the sender did nothing wrong and must not retry forever.
        return response()->json([
            'status' => $duplicate ? 'duplicate' : 'accepted',
            'event_id' => $event->id,
        ], $duplicate ? 200 : 202);
    }
}
