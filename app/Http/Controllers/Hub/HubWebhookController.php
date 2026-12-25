<?php

namespace App\Http\Controllers\Hub;

use App\Http\Controllers\Controller;
use App\Services\Hub\HubAccountSync;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Receives account, company and subscription changes from the Anysio hub. */
class HubWebhookController extends Controller
{
    public function __invoke(Request $request, HubAccountSync $sync): JsonResponse
    {
        if (! $this->validSignature($request)) {
            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        $event = $request->json()->all();
        $id = (string) ($event['id'] ?? '');
        // Each event is applied once, even when the hub sends it again.
        if ($id === '' || ! Cache::add('hub.webhook.'.$id, true, now()->addDay())) {
            return response()->json(['message' => 'Already processed.']);
        }

        $data = (array) ($event['data'] ?? []);
        try {
            match ($event['event'] ?? null) {
                'user.updated' => $sync->syncUser($data),
                'subscription.updated' => $sync->syncSubscription($data),
                'organisation.updated' => $sync->syncOrganisation($data),
                'invoice.updated' => $sync->syncInvoice($data),
                default => null,
            };
        } catch (Throwable $e) {
            // Not applied: let the hub's next retry through instead of answering "Already processed".
            Cache::forget('hub.webhook.'.$id);

            throw $e;
        }

        return response()->json(['message' => 'OK']);
    }

    private function validSignature(Request $request): bool
    {
        $secret = (string) config('hub.webhook_secret');
        $header = (string) $request->header('X-Anysio-Signature', '');
        if ($secret === '' || ! preg_match('/^t=(\d+),v1=([a-f0-9]{64})$/', $header, $m)) {
            return false;
        }
        if (abs(time() - (int) $m[1]) > config('hub.webhook_tolerance')) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $m[1].'.'.$request->getContent(), $secret), $m[2]);
    }
}
