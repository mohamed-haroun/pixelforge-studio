<?php

namespace App\Console\Commands;

use App\Models\Generation;
use App\Services\Pixelforge\GenerationService;
use Illuminate\Console\Command;

class PollGenerations extends Command
{
    protected $signature = 'pixelforge:poll {--limit=50 : How many generations to check}';

    protected $description = 'Reconcile unfinished generations against Pixelforge (webhook fallback)';

    public function handle(GenerationService $generations): int
    {
        $pending = Generation::query()
            ->whereNotIn('status', [Generation::SUCCEEDED, Generation::FAILED])
            ->where('created_at', '<', now()->subSeconds(10))
            ->orderBy('id')
            ->limit((int) $this->option('limit'))
            ->get();

        $this->info("Checking {$pending->count()} unfinished generation(s).");

        foreach ($pending as $generation) {
            $generations->refresh($generation);
            $this->line(" #{$generation->id}: {$generation->refresh()->status}");
        }

        return self::SUCCESS;
    }
}
