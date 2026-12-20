<?php

namespace Tests\Feature;

use App\Jobs\CalculateElectionResults;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\ElectionRound;
use App\Models\User;
use App\Models\Result;
use App\Services\ResultService;
use App\Services\RoundProgressionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ElectionRoundLifecycleApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_organizer_api_updates_qualification_quota_and_rejects_invalid_changes(): void
    {
        $owner = User::factory()->create();
        $election = Election::factory()->create(['created_by' => $owner->id]);
        $first = $this->round($election, 1, 2, 'scheduled');
        $last = $this->round($election, 2, null, 'scheduled');
        Sanctum::actingAs($owner);

        $this->patchJson("/api/v1/elections/{$election->uuid}/rounds/{$first->uuid}", ['candidates_to_advance' => 4])
            ->assertOk();
        $this->assertSame(4, $first->fresh()->candidates_to_advance);

        $this->patchJson("/api/v1/elections/{$election->uuid}/rounds/{$first->uuid}", ['candidates_to_advance' => 0])
            ->assertUnprocessable();
        $this->patchJson("/api/v1/elections/{$election->uuid}/rounds/{$last->uuid}", ['candidates_to_advance' => 1])
            ->assertUnprocessable();
    }

    public function test_non_organizer_cannot_update_qualification_quota(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $election = Election::factory()->create(['created_by' => $owner->id]);
        $round = $this->round($election, 1, 2, 'scheduled');
        $this->round($election, 2, null, 'scheduled');
        Sanctum::actingAs($stranger);

        $this->patchJson("/api/v1/elections/{$election->uuid}/rounds/{$round->uuid}", ['candidates_to_advance' => 3])
            ->assertForbidden();
        $this->assertSame(2, $round->fresh()->candidates_to_advance);
    }

    public function test_results_job_calculates_final_round_results_and_finishes_the_election(): void
    {
        $election = Election::factory()->ongoing()->create();
        $round = $this->round($election, 1, null, 'closed');
        $candidates = Candidate::factory()->approved()->count(2)->create(['election_id' => $election->id]);
        foreach ($candidates as $candidate) {
            $round->candidates()->attach($candidate->id, ['status' => 'eligible']);
        }

        (new CalculateElectionResults($election, $round))->handle(app(ResultService::class), app(\App\Services\RoundProgressionService::class));

        $this->assertSame(2, Result::where('election_round_id', $round->id)->count());
        $this->assertSame('completed', $round->fresh()->status);
        $this->assertSame('closed', $election->fresh()->status->value);
    }

    public function test_lifecycle_command_auto_starts_due_next_round_only_when_enabled(): void
    {
        $autoElection = Election::factory()->ongoing()->create(['auto_advance_rounds' => true]);
        $autoPrevious = $this->round($autoElection, 1, 2, 'completed');
        $autoNext = $this->round($autoElection, 2, null, 'scheduled', now()->subMinute(), now()->addHour());
        $this->attachCandidates($autoPrevious, $autoNext, $autoElection);

        $manualElection = Election::factory()->ongoing()->create(['auto_advance_rounds' => false]);
        $manualPrevious = $this->round($manualElection, 1, 2, 'completed');
        $manualNext = $this->round($manualElection, 2, null, 'scheduled', now()->subMinute(), now()->addHour());
        $this->attachCandidates($manualPrevious, $manualNext, $manualElection);

        $this->artisan('elections:process-lifecycle')->assertSuccessful();

        $this->assertSame('active', $autoNext->fresh()->status);
        $this->assertSame('scheduled', $manualNext->fresh()->status);
    }

    public function test_lifecycle_command_closes_expired_active_round_and_dispatches_result_calculation(): void
    {
        Queue::fake();
        $election = Election::factory()->ongoing()->create();
        $round = $this->round($election, 1, null, 'active', now()->subHours(2), now()->subMinute());

        $this->artisan('elections:process-lifecycle')->assertSuccessful();

        $this->assertSame('closed', $round->fresh()->status);
        Queue::assertPushed(CalculateElectionResults::class);
    }

    private function round(Election $election, int $number, ?int $advance, string $status, $start = null, $end = null): ElectionRound
    {
        return ElectionRound::create([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'election_id' => $election->id,
            'round_number' => $number,
            'candidates_to_advance' => $advance,
            'starts_at' => $start ?? now()->subHour(),
            'ends_at' => $end ?? now()->addHour(),
            'status' => $status,
        ]);
    }

    private function attachCandidates(ElectionRound $previous, ElectionRound $next, Election $election): void
    {
        Candidate::factory()->approved()->count(2)->create(['election_id' => $election->id])->each(function (Candidate $candidate) use ($previous, $next): void {
            $previous->candidates()->attach($candidate->id, ['status' => 'qualified']);
            $next->candidates()->attach($candidate->id, ['status' => 'eligible']);
        });
    }
}
