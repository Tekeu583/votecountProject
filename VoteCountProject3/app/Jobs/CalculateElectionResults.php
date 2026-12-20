<?php

namespace App\Jobs;

use App\Models\Election;
use App\Models\ElectionRound;
use App\Services\RoundProgressionService;
use App\Services\ResultService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;

class CalculateElectionResults implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, SerializesModels;

    public int $timeout = 3600;

    public string $queue = 'high';

    protected Election $election;
    protected ?ElectionRound $round;

    public function __construct(Election $election, ?ElectionRound $round = null)
    {
        $this->election = $election;
        $this->round = $round;
    }

    public function handle(ResultService $resultService, RoundProgressionService $roundProgressionService): void
    {
        $lockKey = "results_calculation_{$this->election->id}_".($this->round?->id ?? 'legacy');
        Cache::lock($lockKey, 60)->get(function () use ($resultService, $roundProgressionService) {
            $resultService->calculateResults($this->election, $this->round);
            if ($this->round) {
                $roundProgressionService->afterResultsCalculated($this->round);
            }
        });
    }
}
