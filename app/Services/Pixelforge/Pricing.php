<?php

namespace App\Services\Pixelforge;

use App\Support\Money;
use Illuminate\Support\Facades\Cache;

/**
 * Turns Pixelforge token usage into money.
 *
 * Pixelforge never sends a price: it sends token counts, and the rates that were
 * in force when a generation was created. Everything here is integer maths on
 * nanodollars so a total is never off by a rounding cent.
 */
class Pricing
{
    public function __construct(private readonly PixelforgeClient $client) {}

    /**
     * The published pricing document (rates + token rules), cached briefly.
     */
    public function document(): array
    {
        return Cache::remember('pixelforge.pricing', 3600, fn () => $this->client->pricing());
    }

    /**
     * Rates converted to nanodollars per 1M tokens, ready for integer maths.
     */
    public function rates(): array
    {
        return $this->normaliseRates($this->document()['rates'] ?? []);
    }

    public function normaliseRates(array $rates): array
    {
        $normalised = [];

        foreach (['input_text_tokens', 'input_image_tokens', 'output_tokens', 'reasoning_tokens'] as $key) {
            $normalised[$key] = Money::fromUsdString((string) ($rates[$key] ?? '0'));
        }

        return $normalised;
    }

    /**
     * Exact provider cost of a finished generation, from its usage and the rates
     * that were fixed when it was created.
     */
    public function costFromUsage(array $usage, array $ratesNanoPerMillion): int
    {
        $total = 0;

        foreach (['input_text_tokens', 'input_image_tokens', 'output_tokens', 'reasoning_tokens'] as $key) {
            $tokens = (int) ($usage[$key] ?? 0);
            $rate = (int) ($ratesNanoPerMillion[$key] ?? 0);

            if ($tokens === 0 || $rate === 0) {
                continue;
            }

            // tokens * (nano per 1M tokens) / 1M, rounded half up to the nanodollar.
            $total += intdiv($tokens * $rate + 500_000, 1_000_000);
        }

        return $total;
    }

    /**
     * What a generation will cost before it runs, and the most it can cost.
     *
     * Output tokens are exact for a quality/size pair, reference images are
     * exact, but text tokens are only known within 15% and reasoning tokens
     * within a quality range, so the up-front number is an estimate with a
     * worst case beside it.
     */
    public function estimate(string $prompt, string $size, string $quality, int $referenceImages = 0): array
    {
        $document = $this->document();
        $tokens = $document['tokens'] ?? [];
        $rates = $this->normaliseRates($document['rates'] ?? []);

        $charsPerToken = max(1, (int) ($tokens['characters_per_text_token'] ?? 4));
        $variance = (float) ($tokens['text_token_variance'] ?? 0.15);
        $perReferenceImage = (int) ($tokens['per_reference_image'] ?? 765);

        $characters = mb_strlen($prompt, 'UTF-8');
        $textTokens = (int) ceil($characters / $charsPerToken);
        $textTokensMax = (int) ceil($textTokens * (1 + $variance));

        $outputTokens = (int) ($tokens['output'][$quality][$size] ?? 0);
        $reasoningMin = (int) ($tokens['reasoning'][$quality]['min'] ?? 0);
        $reasoningMax = (int) ($tokens['reasoning'][$quality]['max'] ?? 0);

        $imageTokens = $perReferenceImage * $referenceImages;

        $estimated = $this->costFromUsage([
            'input_text_tokens' => $textTokens,
            'input_image_tokens' => $imageTokens,
            'output_tokens' => $outputTokens,
            'reasoning_tokens' => intdiv($reasoningMin + $reasoningMax, 2),
        ], $rates);

        $maximum = $this->costFromUsage([
            'input_text_tokens' => $textTokensMax,
            'input_image_tokens' => $imageTokens,
            'output_tokens' => $outputTokens,
            'reasoning_tokens' => $reasoningMax,
        ], $rates);

        return [
            'rates' => $rates,
            'tokens' => [
                'input_text_tokens' => $textTokens,
                'input_image_tokens' => $imageTokens,
                'output_tokens' => $outputTokens,
                'reasoning_tokens' => intdiv($reasoningMin + $reasoningMax, 2),
            ],
            'estimated_cost_nano' => $estimated,
            'max_cost_nano' => $maximum,
            'estimated_charge_nano' => Money::withMarkup($estimated),
            'max_charge_nano' => Money::withMarkup($maximum),
        ];
    }
}
