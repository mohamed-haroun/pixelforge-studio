<?php

namespace App\Http\Controllers;

use App\Models\Generation;
use App\Services\Pixelforge\GenerationService;
use App\Services\Pixelforge\InsufficientCreditsException;
use App\Services\Pixelforge\PixelforgeException;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;

class GenerationController extends Controller
{
    public function __construct(private readonly GenerationService $generations) {}

    public function index(Request $request)
    {
        $user = $request->user();

        // Anything that has gone quiet gets a poll, so a missed webhook never
        // leaves a generation (or its cost) hanging.
        $this->generations->refreshStale($user);

        $generations = $user->generations()
            ->orderByDesc('id')
            ->paginate(12)
            ->withQueryString()
            ->through(fn (Generation $generation) => $this->present($generation));

        return Inertia::render('Generations/Index', [
            'generations' => $generations,
            'balance' => Money::format((int) $user->credit_balance_nano),
            'balanceNano' => (int) $user->credit_balance_nano,
            'options' => $this->options(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'prompt' => ['required', 'string', 'max:4000'],
            'size' => ['required', 'in:1024x1024,1536x1024,1024x1536'],
            'quality' => ['required', 'in:low,medium,high'],
            'reference_images' => ['nullable', 'array', 'max:4'],
            'reference_images.*' => ['nullable', 'url:http,https'],
        ]);

        try {
            $generation = $this->generations->submit($request->user(), $data);
        } catch (InsufficientCreditsException $e) {
            return back()->withErrors([
                'prompt' => sprintf(
                    'Not enough credit: this can cost up to %s and you have %s. Top up to continue.',
                    Money::format($e->neededNano),
                    Money::format($e->availableNano),
                ),
            ])->withInput();
        } catch (PixelforgeException $e) {
            return back()->withErrors(['prompt' => $e->userMessage()])->withInput();
        }

        return redirect()
            ->route('generations.index')
            ->with('success', $generation->status === Generation::FAILED
                ? 'Pixelforge rejected that generation. Nothing was charged.'
                : 'Generation submitted.');
    }

    public function show(Request $request, Generation $generation)
    {
        $this->authorizeGeneration($request, $generation);

        if (! $generation->isFinished()) {
            $this->generations->refresh($generation);
            $generation->refresh();
        }

        return Inertia::render('Generations/Show', [
            'generation' => $this->present($generation, detailed: true),
        ]);
    }

    public function refresh(Request $request, Generation $generation)
    {
        $this->authorizeGeneration($request, $generation);

        $this->generations->refresh($generation);

        return response()->json(['generation' => $this->present($generation->refresh())]);
    }

    /**
     * Live cost preview for the composer. Cheap, but still cached per input.
     */
    public function quote(Request $request)
    {
        $data = $request->validate([
            'prompt' => ['nullable', 'string', 'max:4000'],
            'size' => ['required', 'in:1024x1024,1536x1024,1024x1536'],
            'quality' => ['required', 'in:low,medium,high'],
            'reference_images' => ['nullable', 'array', 'max:4'],
        ]);

        $referenceImages = count(array_filter((array) ($data['reference_images'] ?? [])));
        $prompt = (string) ($data['prompt'] ?? '');

        $cacheKey = 'quote:'.md5($prompt.'|'.$data['size'].'|'.$data['quality'].'|'.$referenceImages);

        $quote = Cache::remember($cacheKey, 300, fn () => $this->generations->quote(
            $prompt,
            $data['size'],
            $data['quality'],
            $referenceImages,
        ));

        return response()->json([
            'estimated_cost' => Money::format($quote['estimated_cost_nano']),
            'max_cost' => Money::format($quote['max_cost_nano']),
            'estimated_charge' => Money::format($quote['estimated_charge_nano']),
            'max_charge' => Money::format($quote['max_charge_nano']),
            'estimated_charge_nano' => $quote['estimated_charge_nano'],
            'max_charge_nano' => $quote['max_charge_nano'],
            'tokens' => $quote['tokens'],
        ]);
    }

    /**
     * Lightweight status feed the history page polls while work is in flight.
     */
    public function status(Request $request)
    {
        $ids = collect($request->input('ids', []))->filter(fn ($id) => is_numeric($id))->take(50);

        $rows = $request->user()->generations()
            ->whereIn('id', $ids)
            ->get()
            ->map(fn (Generation $generation) => [
                'id' => $generation->id,
                'status' => $generation->status,
                'charged' => $generation->charged_nano !== null ? Money::format((int) $generation->charged_nano) : null,
                'image_url' => $generation->image_url,
                'error_message' => $generation->error_message,
            ]);

        return response()->json(['generations' => $rows]);
    }

    private function authorizeGeneration(Request $request, Generation $generation): void
    {
        abort_unless($generation->user_id === $request->user()->getKey(), 404);
    }

    private function options(): array
    {
        return [
            'sizes' => [
                ['value' => '1024x1024', 'label' => 'Square · 1024 × 1024'],
                ['value' => '1536x1024', 'label' => 'Landscape · 1536 × 1024'],
                ['value' => '1024x1536', 'label' => 'Portrait · 1024 × 1536'],
            ],
            'qualities' => [
                ['value' => 'low', 'label' => 'Low', 'hint' => 'Fastest, cheapest'],
                ['value' => 'medium', 'label' => 'Medium', 'hint' => 'Balanced'],
                ['value' => 'high', 'label' => 'High', 'hint' => 'Most detail'],
            ],
            'markup' => '25%',
        ];
    }

    private function present(Generation $generation, bool $detailed = false): array
    {
        return [
            'id' => $generation->id,
            'status' => $generation->status,
            'prompt' => $generation->prompt,
            'size' => $generation->size,
            'quality' => $generation->quality,
            'reference_images' => $generation->reference_images ?? [],
            'estimated_charge' => Money::format((int) $generation->estimated_charge_nano),
            'max_charge' => Money::format((int) $generation->max_charge_nano),
            'charged' => $generation->charged_nano !== null ? Money::format((int) $generation->charged_nano) : null,
            'provider_cost' => $generation->provider_cost_nano !== null ? Money::format((int) $generation->provider_cost_nano) : null,
            'image_url' => $generation->image_url,
            'image_expires_at' => $generation->image_url_expires_at?->toIso8601String(),
            'error_message' => $generation->error_message,
            'created_at' => $generation->created_at?->toIso8601String(),
            'completed_at' => $generation->completed_at?->toIso8601String(),
            'usage' => $detailed ? $generation->usage : null,
            'rates' => $detailed ? $this->presentRates($generation->rates) : null,
            'breakdown' => $detailed ? $this->breakdown($generation) : [],
            'markup' => $detailed && $generation->charged_nano !== null
                ? Money::format((int) $generation->charged_nano - (int) $generation->provider_cost_nano)
                : null,
        ];
    }

    /**
     * Per-token-type cost breakdown for a finished generation.
     */
    private function breakdown(Generation $generation): array
    {
        if (! $generation->usage || ! $generation->rates) {
            return [];
        }

        $labels = [
            'input_text_tokens' => 'Input text',
            'input_image_tokens' => 'Reference images',
            'output_tokens' => 'Output',
            'reasoning_tokens' => 'Reasoning',
        ];

        $rows = [];

        foreach ($labels as $key => $label) {
            $tokens = (int) ($generation->usage[$key] ?? 0);
            $rate = (int) ($generation->rates[$key] ?? 0);

            if ($tokens === 0) {
                continue;
            }

            $rows[] = [
                'label' => $label,
                'tokens' => $tokens,
                'rate' => Money::format($rate, 2).' / 1M',
                'cost' => Money::format(intdiv($tokens * $rate + 500_000, 1_000_000)),
            ];
        }

        return $rows;
    }

    private function presentRates(?array $rates): ?array
    {
        if (! $rates) {
            return null;
        }

        return collect($rates)->map(fn ($rate) => Money::format((int) $rate, 2).' / 1M')->all();
    }
}
