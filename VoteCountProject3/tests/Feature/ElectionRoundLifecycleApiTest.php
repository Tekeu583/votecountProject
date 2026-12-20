<?php

namespace Tests\Feature;

use App\Jobs\CalculateElectionResults;
use App\Models\Candidate;
use App\Models\CandidateApplication;
use App\Models\Election;
use App\Models\ElectionRound;
use App\Models\Result;
use App\Models\User;
use App\Services\ResultService;
use App\Services\RoundProgressionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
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

    public function test_organizer_can_update_public_candidacy_window_before_any_application(): void
    {
        $owner = User::factory()->create();
        $election = Election::factory()->create([
            'created_by' => $owner->id,
            'start_at' => '2026-12-20 23:30:00',
            'candidacy_start_at' => '2026-12-20 20:00:00',
            'candidacy_end_at' => '2026-12-20 21:00:00',
        ]);
        Sanctum::actingAs($owner);

        $this->patchJson("/api/v1/elections/{$election->uuid}/candidacy-window", [
            'candidacy_start_at' => '2026-12-20T22:22:00Z',
            'candidacy_end_at' => '2026-12-20T23:30:00Z',
        ])->assertOk();

        $this->assertSame('2026-12-20 22:22:00', $election->fresh()->candidacy_start_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-20 23:30:00', $election->fresh()->candidacy_end_at->utc()->format('Y-m-d H:i:s'));
    }

    public function test_organizer_cannot_update_candidacy_window_after_an_application_was_submitted(): void
    {
        $owner = User::factory()->create();
        $election = Election::factory()->create(['created_by' => $owner->id]);
        CandidateApplication::create([
            'uuid' => (string) Str::uuid(),
            'election_id' => $election->id,
            'first_name' => 'Awa',
            'last_name' => 'Nkeng',
            'email' => 'awa@example.com',
            'phone' => '600000000',
        ]);
        Sanctum::actingAs($owner);

        $this->patchJson("/api/v1/elections/{$election->uuid}/candidacy-window", [
            'candidacy_start_at' => now()->addHour()->toIso8601String(),
            'candidacy_end_at' => now()->addHours(2)->toIso8601String(),
        ])->assertStatus(409);
    }

    public function test_results_job_calculates_final_round_results_and_finishes_the_election(): void
    {
        $election = Election::factory()->ongoing()->create();
        $round = $this->round($election, 1, null, 'closed');
        $candidates = Candidate::factory()->approved()->count(2)->create(['election_id' => $election->id]);
        foreach ($candidates as $candidate) {
            $round->candidates()->attach($candidate->id, ['status' => 'eligible']);
        }

        (new CalculateElectionResults($election, $round))->handle(app(ResultService::class), app(RoundProgressionService::class));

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
            'uuid' => (string) Str::uuid(),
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
