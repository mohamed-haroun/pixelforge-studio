<?php

namespace App\Services\Pixelforge;

use App\Models\Generation;
use App\Models\PixelforgeEvent;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class GenerationService
{
    public function __construct(
        private readonly PixelforgeClient $client,
        private readonly Pricing $pricing,
        private readonly Ledger $ledger,
    ) {}

    /**
     * Quote a generation without creating anything: what it should cost and the
     * most it can cost.
     */
    public function quote(string $prompt, string $size, string $quality, int $referenceImages = 0): array
    {
        return $this->pricing->estimate($prompt, $size, $quality, $referenceImages);
    }

    /**
     * Submit a generation: reserve credit, create it at Pixelforge, then apply
     * whatever Pixelforge already told us about it.
     *
     * @throws InsufficientCreditsException
     * @throws PixelforgeException
     */
    public function submit(User $user, array $input): Generation
    {
        $prompt = (string) $input['prompt'];
        $size = (string) ($input['size'] ?? '1024x1024');
        $quality = (string) ($input['quality'] ?? 'medium');
        $referenceImages = array_values(array_filter((array) ($input['reference_images'] ?? [])));

        $quote = $this->quote($prompt, $size, $quality, count($referenceImages));

        $generation = new Generation([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->getKey(),
            'status' => Generation::QUEUED,
            'prompt' => $prompt,
            'size' => $size,
            'quality' => $quality,
            'reference_images' => $referenceImages,
            'rates' => $quote['rates'],
            'estimated_cost_nano' => $quote['estimated_cost_nano'],
            'max_cost_nano' => $quote['max_cost_nano'],
            'estimated_charge_nano' => $quote['estimated_charge_nano'],
            'max_charge_nano' => $quote['max_charge_nano'],
        ]);

        DB::transaction(function () use ($generation, $user, $quote) {
            $balance = (int) User::query()->whereKey($user->getKey())->lockForUpdate()->value('credit_balance_nano');

            // Reserve the worst case up front, so a generation can never push a
            // balance below zero, and settle to the real price when it finishes.
            if ($balance < $quote['max_charge_nano']) {
                throw new InsufficientCreditsException($quote['max_charge_nano'], $balance);
            }

            $generation->save();
            $generation->reserved_nano = $quote['max_charge_nano'];
            $generation->save();

            $this->ledger->hold($generation, $quote['max_charge_nano']);
        });

        $payload = [
            'prompt' => $prompt,
            'size' => $size,
            'quality' => $quality,
            // Lets a webhook that beats our own HTTP response still find this row.
            'metadata' => ['local_id' => $generation->uuid],
        ];

        if ($referenceImages !== []) {
            $payload['reference_images'] = $referenceImages;
        }

        try {
            $object = $this->client->createGeneration($payload, $generation->uuid);
        } catch (PixelforgeException $e) {
            $this->handleCreateFailure($generation, $e);

            throw $e;
        }

        $this->applyObject($generation, $object);
        $this->applyPendingEvents($generation);

        return $generation->refresh();
    }

    private function handleCreateFailure(Generation $generation, PixelforgeException $e): void
    {
        DB::transaction(function () use ($generation, $e) {
            $fresh = Generation::query()->whereKey($generation->getKey())->lockForUpdate()->firstOrFail();

            if ($e->nothingWasCreated) {
                // Definitive rejection: nothing exists at Pixelforge and nothing was billed.
                $fresh->status = Generation::FAILED;
                $fresh->error_code = $e->errorCode;
                $fresh->error_message = $e->userMessage();
                $fresh->provider_cost_nano = 0;
                $fresh->charged_nano = 0;
                $fresh->completed_at = now();
                $this->ledger->releaseHold($fresh);
                $fresh->save();

                return;
            }

            // Unknown outcome (timeout, or limits exhausted): keep the row open.
            // The webhook or the reconciler will tell us what really happened.
            $fresh->error_code = $e->errorCode;
            $fresh->error_message = $e->userMessage().' We are still checking whether it was created.';
            $fresh->save();
        });
    }

    /**
     * Move a generation forward from a Pixelforge generation object.
     *
     * Safe to call any number of times, from any source, in any order: the
     * status only ever moves forward, and money is settled exactly once.
     */
    public function applyObject(Generation $generation, array $object): void
    {
        DB::transaction(function () use ($generation, $object) {
            $fresh = Generation::query()->whereKey($generation->getKey())->lockForUpdate()->first();

            if (! $fresh) {
                return;
            }

            $fresh->last_checked_at = now();

            if (! $fresh->pixelforge_id && ! empty($object['id'])) {
                $fresh->pixelforge_id = $object['id'];
            }

            $incoming = $object['status'] ?? null;

            if (! in_array($incoming, [Generation::QUEUED, Generation::PROCESSING, Generation::SUCCEEDED, Generation::FAILED], true)) {
                $fresh->save();

                return;
            }

            if ($fresh->isFinished()) {
                $fresh->save();

                return;
            }

            if (Generation::statusRank($incoming) <= Generation::statusRank($fresh->status)) {
                $fresh->save();

                return;
            }

            $fresh->status = $incoming;
            $fresh->pixelforge_created_at = $this->timestamp($object['created_at'] ?? null) ?? $fresh->pixelforge_created_at;

            if ($incoming === Generation::PROCESSING) {
                $fresh->started_at = $this->timestamp($object['started_at'] ?? null) ?? now();
            }

            if ($incoming === Generation::SUCCEEDED) {
                $this->settleSucceeded($fresh, $object);
            }

            if ($incoming === Generation::FAILED) {
                $this->settleFailed($fresh, $object);
            }

            $fresh->save();
        });

        $generation->refresh();
    }

    private function settleSucceeded(Generation $generation, array $object): void
    {
        if ($generation->charged_nano !== null) {
            return;
        }

        $usage = (array) ($object['usage'] ?? []);
        $rates = ! empty($object['rates'])
            ? $this->pricing->normaliseRates((array) $object['rates'])
            : (array) $generation->rates;

        $cost = $this->pricing->costFromUsage($usage, $rates);
        $charge = Money::withMarkup($cost);

        $generation->usage = $usage;
        $generation->rates = $rates;
        $generation->provider_cost_nano = $cost;
        $generation->charged_nano = $charge;
        $generation->image_url = $object['image_url'] ?? null;
        $generation->image_url_expires_at = $this->timestamp($object['image_url_expires_at'] ?? null);
        $generation->completed_at = $this->timestamp($object['completed_at'] ?? null) ?? now();
        $generation->error_code = null;
        $generation->error_message = null;

        $this->ledger->releaseHold($generation);
        $this->ledger->charge($generation, $charge);
    }

    private function settleFailed(Generation $generation, array $object): void
    {
        if ($generation->charged_nano !== null) {
            return;
        }

        $generation->provider_cost_nano = 0;
        $generation->charged_nano = 0;
        $generation->error_code = $object['error']['code'] ?? 'generation_failed';
        $generation->error_message = $object['error']['message'] ?? 'The generation failed.';
        $generation->completed_at = $this->timestamp($object['completed_at'] ?? null) ?? now();

        // A failed generation is free: give the reservation straight back.
        $this->ledger->releaseHold($generation);
    }

    /**
     * Apply a stored webhook event to its generation, if that generation exists.
     */
    public function applyEvent(PixelforgeEvent $event): void
    {
        if ($event->applied) {
            return;
        }

        $generation = $this->findGenerationForEvent($event);

        if (! $generation) {
            // The event beat the create response. It stays pending and is applied
            // as soon as we learn our own generation id.
            return;
        }

        $object = $event->payload['data']['object'] ?? null;

        if (is_array($object) && ($event->type ?? '') !== 'ping') {
            $this->applyObject($generation, $object);
        }

        $event->applied = true;
        $event->save();
    }

    public function applyPendingEvents(Generation $generation): void
    {
        if (! $generation->pixelforge_id) {
            return;
        }

        PixelforgeEvent::query()
            ->where('pixelforge_generation_id', $generation->pixelforge_id)
            ->where('applied', false)
            ->orderBy('id')
            ->get()
            ->each(fn (PixelforgeEvent $event) => $this->applyEvent($event));
    }

    private function findGenerationForEvent(PixelforgeEvent $event): ?Generation
    {
        if ($event->pixelforge_generation_id) {
            $generation = Generation::query()->where('pixelforge_id', $event->pixelforge_generation_id)->first();

            if ($generation) {
                return $generation;
            }
        }

        $localId = $event->payload['data']['object']['metadata']['local_id'] ?? null;

        return $localId ? Generation::query()->where('uuid', $localId)->first() : null;
    }

    /**
     * Poll Pixelforge for generations that have gone quiet, so a lost webhook
     * never leaves a generation stuck (or a cost unrecorded).
     */
    public function refreshStale(User $user, int $limit = 5): void
    {
        $stale = Generation::query()
            ->where('user_id', $user->getKey())
            ->whereNotIn('status', [Generation::SUCCEEDED, Generation::FAILED])
            ->where(fn ($query) => $query->whereNull('last_checked_at')->orWhere('last_checked_at', '<', now()->subSeconds(8)))
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($stale as $generation) {
            $this->refresh($generation);
        }
    }

    public function refresh(Generation $generation): void
    {
        if ($generation->isFinished()) {
            return;
        }

        if (! $generation->pixelforge_id) {
            // Never reached Pixelforge, and nothing will ever reference it.
            if ($generation->created_at && $generation->created_at->lt(now()->subMinutes(10))) {
                DB::transaction(function () use ($generation) {
                    $fresh = Generation::query()->whereKey($generation->getKey())->lockForUpdate()->first();

                    if (! $fresh || $fresh->pixelforge_id || $fresh->isFinished()) {
                        return;
                    }

                    $fresh->status = Generation::FAILED;
                    $fresh->error_code = 'never_created';
                    $fresh->error_message = 'Pixelforge never confirmed this generation, so it was not billed.';
                    $fresh->provider_cost_nano = 0;
                    $fresh->charged_nano = 0;
                    $fresh->completed_at = now();
                    $fresh->last_checked_at = now();
                    $this->ledger->releaseHold($fresh);
                    $fresh->save();
                });
            }

            return;
        }

        try {
            $object = $this->client->getGeneration($generation->pixelforge_id);
        } catch (PixelforgeException $e) {
            Log::warning('pixelforge.poll.failed', ['generation' => $generation->id, 'error' => $e->errorCode]);

            return;
        }

        $this->applyObject($generation, $object);
        $this->applyPendingEvents($generation);
    }

    private function timestamp(?string $value): ?\Illuminate\Support\Carbon
    {
        if (! $value) {
            return null;
        }

        try {
            return \Illuminate\Support\Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
