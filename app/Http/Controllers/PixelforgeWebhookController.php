<?php

namespace App\Http\Controllers;

use App\Models\PixelforgeEvent;
use App\Services\Pixelforge\GenerationService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PixelforgeWebhookController extends Controller
{
    public function __construct(private readonly GenerationService $generations) {}

    public function __invoke(Request $request)
    {
        // Verify against the raw body, before any decoding.
        $payload = $request->getContent();

        if (! $this->signatureIsValid($payload, (string) $request->header('Pixelforge-Signature'))) {
            Log::warning('pixelforge.webhook.bad_signature', ['ip' => $request->ip()]);

            return response()->json(['error' => 'Invalid signature'], 400);
        }

        $event = json_decode($payload, true);

        if (! is_array($event) || empty($event['id'])) {
            return response()->json(['error' => 'Malformed event'], 400);
        }

        try {
            $record = PixelforgeEvent::create([
                'event_id' => $event['id'],
                'type' => $event['type'] ?? null,
                'pixelforge_generation_id' => $event['data']['object']['id'] ?? null,
                'delivery_attempt' => (int) ($request->header('Pixelforge-Delivery-Attempt') ?: 1),
                'payload' => $event,
                'applied' => false,
                'received_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            // At-least-once delivery: we have seen this event before. Acknowledge
            // it, but never apply it twice.
            return response()->json(['status' => 'duplicate'], 200);
        }

        $this->generations->applyEvent($record);

        return response()->noContent();
    }

    private function signatureIsValid(string $payload, string $header): bool
    {
        $secret = (string) config('services.pixelforge.webhook_secret');

        if ($secret === '' || $header === '') {
            return false;
        }

        $parts = [];

        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', $part, 2), 2, '');
            $parts[trim($key)] = trim($value);
        }

        $timestamp = (int) ($parts['t'] ?? 0);
        $signature = (string) ($parts['v1'] ?? '');

        if ($timestamp === 0 || $signature === '') {
            return false;
        }

        // Reject replays of old signed payloads.
        if (abs(time() - $timestamp) > 300) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

        return hash_equals($expected, $signature);
    }
}
