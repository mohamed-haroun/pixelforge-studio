<?php

namespace App\Services\Pixelforge;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PixelforgeClient
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $baseUrl,
    ) {}

    public static function make(): self
    {
        return new self(
            (string) config('services.pixelforge.key'),
            rtrim((string) config('services.pixelforge.base_url'), '/'),
        );
    }

    /**
     * Pricing is public: no key needed. Cached by the caller.
     */
    public function pricing(): array
    {
        $response = $this->request()->get($this->baseUrl.'/pricing');
        $this->guard($response);

        return $response->json();
    }

    /**
     * Create a generation, retrying only the failures that are safe to retry.
     *
     * Every attempt reuses the same Idempotency-Key, so a retry after a timeout
     * can never create a second generation.
     */
    public function createGeneration(array $payload, string $idempotencyKey, int $maxAttempts = 4): array
    {
        $attempt = 0;

        while (true) {
            $attempt++;

            try {
                $response = $this->request()
                    ->withHeaders(['Idempotency-Key' => $idempotencyKey])
                    ->post($this->baseUrl.'/generations', $payload);
            } catch (ConnectionException $e) {
                if ($attempt >= $maxAttempts) {
                    throw new PixelforgeException('Could not reach Pixelforge: '.$e->getMessage(), 'connection_error');
                }
                $this->sleep(1);
                continue;
            }

            if ($response->successful()) {
                return $response->json();
            }

            $body = (array) $response->json();
            $code = $body['error']['code'] ?? 'unknown';

            $retryable = $response->status() === 503
                || in_array($code, ['rate_limit_exceeded', 'concurrency_limit_exceeded', 'overloaded'], true);

            if (! $retryable) {
                throw PixelforgeException::fromResponse($body, $response->status());
            }

            if ($attempt >= $maxAttempts) {
                throw PixelforgeException::fromResponse($body, $response->status());
            }

            // Respect Retry-After, but never park a web request for long.
            $retryAfter = (int) ($response->header('Retry-After') ?: 1);
            $this->sleep(min(max($retryAfter, 1), 3) * $attempt);

            Log::info('pixelforge.create.retry', ['attempt' => $attempt, 'code' => $code]);
        }
    }

    public function getGeneration(string $id): array
    {
        $response = $this->request()->get($this->baseUrl.'/generations/'.$id);
        $this->guard($response);

        return $response->json();
    }

    public function usage(?string $startDate = null, ?string $endDate = null): array
    {
        $response = $this->request()->get($this->baseUrl.'/usage', array_filter([
            'start_date' => $startDate,
            'end_date' => $endDate,
        ]));
        $this->guard($response);

        return $response->json();
    }

    private function request()
    {
        return Http::withToken($this->apiKey)
            ->acceptJson()
            ->asJson()
            ->timeout(20)
            ->connectTimeout(8);
    }

    private function guard(Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        throw PixelforgeException::fromResponse((array) $response->json(), $response->status());
    }

    private function sleep(int $seconds): void
    {
        usleep($seconds * 1_000_000);
    }
}
