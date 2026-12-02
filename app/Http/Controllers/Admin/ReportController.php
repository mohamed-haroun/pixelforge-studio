<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Generation;
use App\Models\PixelforgeEvent;
use App\Services\Pixelforge\PixelforgeClient;
use App\Services\Pixelforge\PixelforgeException;
use App\Support\Money;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ReportController extends Controller
{
    public function __construct(private readonly PixelforgeClient $client) {}

    public function index(Request $request)
    {
        $days = max(1, min((int) $request->integer('days', 14), 92));

        $start = now('UTC')->subDays($days - 1)->startOfDay();
        $end = now('UTC')->endOfDay();

        $generations = Generation::query()
            ->with('user:id,name,email')
            ->where('status', Generation::SUCCEEDED)
            ->whereBetween('completed_at', [$start, $end])
            ->get();

        $byDay = [];
        $byUser = [];

        for ($cursor = $start->copy(); $cursor->lte($end); $cursor->addDay()) {
            $byDay[$cursor->toDateString()] = [
                'date' => $cursor->toDateString(),
                'generations' => 0,
                'charged_nano' => 0,
                'provider_cost_nano' => 0,
            ];
        }

        foreach ($generations as $generation) {
            $date = $generation->completed_at->copy()->utc()->toDateString();

            if (! isset($byDay[$date])) {
                continue;
            }

            $byDay[$date]['generations']++;
            $byDay[$date]['charged_nano'] += (int) $generation->charged_nano;
            $byDay[$date]['provider_cost_nano'] += (int) $generation->provider_cost_nano;

            $userId = $generation->user_id;

            $byUser[$userId] ??= [
                'user' => $generation->user?->name ?? 'Unknown',
                'email' => $generation->user?->email ?? '',
                'generations' => 0,
                'charged_nano' => 0,
                'provider_cost_nano' => 0,
            ];

            $byUser[$userId]['generations']++;
            $byUser[$userId]['charged_nano'] += (int) $generation->charged_nano;
            $byUser[$userId]['provider_cost_nano'] += (int) $generation->provider_cost_nano;
        }

        $providerUsage = $this->providerUsage($start->toDateString(), $end->toDateString());
        $providerByDate = collect($providerUsage['data'] ?? [])->keyBy('date');

        $rows = collect($byDay)
            ->sortKeysDesc()
            ->map(function (array $row) use ($providerByDate) {
                $providerCost = (int) $row['provider_cost_nano'];
                $reported = isset($providerByDate[$row['date']])
                    ? Money::fromUsdString((string) $providerByDate[$row['date']]['cost_usd'])
                    : null;

                return [
                    'date' => $row['date'],
                    'generations' => $row['generations'],
                    'charged' => Money::format($row['charged_nano']),
                    'provider_cost' => Money::format($providerCost),
                    'profit' => Money::format($row['charged_nano'] - $providerCost),
                    'pixelforge_reported' => $reported === null ? null : Money::format($reported),
                    'difference' => $reported === null ? null : Money::format($providerCost - $reported),
                    'matches' => $reported === null ? null : $providerCost === $reported,
                ];
            })
            ->values();

        $totalCharged = array_sum(array_column($byDay, 'charged_nano'));
        $totalProviderCost = array_sum(array_column($byDay, 'provider_cost_nano'));
        $providerTotal = isset($providerUsage['total']['cost_usd'])
            ? Money::fromUsdString((string) $providerUsage['total']['cost_usd'])
            : null;

        return Inertia::render('Admin/Report', [
            'days' => $days,
            'rows' => $rows,
            'users' => collect($byUser)->map(fn (array $row) => [
                'user' => $row['user'],
                'email' => $row['email'],
                'generations' => $row['generations'],
                'charged' => Money::format($row['charged_nano']),
                'provider_cost' => Money::format($row['provider_cost_nano']),
                'profit' => Money::format($row['charged_nano'] - $row['provider_cost_nano']),
            ])->values(),
            'totals' => [
                'charged' => Money::format($totalCharged),
                'provider_cost' => Money::format($totalProviderCost),
                'profit' => Money::format($totalCharged - $totalProviderCost),
                'pixelforge_reported' => $providerTotal === null ? null : Money::format($providerTotal),
                'difference' => $providerTotal === null ? null : Money::format($totalProviderCost - $providerTotal),
                'matches' => $providerTotal === null ? null : $totalProviderCost === $providerTotal,
            ],
            'providerError' => $providerUsage['error'] ?? null,
            'webhookLog' => PixelforgeEvent::query()
                ->orderByDesc('id')
                ->limit(25)
                ->get()
                ->map(fn (PixelforgeEvent $event) => [
                    'event_id' => $event->event_id,
                    'type' => $event->type,
                    'generation' => $event->pixelforge_generation_id,
                    'attempt' => $event->delivery_attempt,
                    'applied' => $event->applied,
                    'received_at' => $event->received_at?->toIso8601String(),
                ]),
            'webhookStats' => [
                'received' => PixelforgeEvent::count(),
                'applied' => PixelforgeEvent::where('applied', true)->count(),
                'pending' => PixelforgeEvent::where('applied', false)->count(),
            ],
        ]);
    }

    /**
     * What Pixelforge says we were billed, per UTC day. Our own provider costs
     * have to match this.
     */
    private function providerUsage(string $start, string $end): array
    {
        try {
            return $this->client->usage($start, $end);
        } catch (PixelforgeException $e) {
            return ['error' => $e->getMessage()];
        }
    }
}
