<?php

namespace Tests\Feature;

use App\Models\Candidate;
use App\Models\Category;
use App\Models\Election;
use App\Models\ElectionRound;
use App\Models\Result;
use App\Services\RoundProgressionService;
use App\Services\ElectionService;
use App\DTOs\ElectionDTO;
use App\Models\Organization;
use App\Models\User;
use App\Models\Elector;
use App\Models\VoterSession;
use App\DTOs\VoteDTO;
use App\Services\VotingService;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoundProgressionServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_qualifies_the_highest_ranked_candidates_and_marks_the_rest_eliminated(): void
    {
        [$election, $round, $nextRound, , $candidates] = $this->makeRounds(3);
        $this->addResults($round, $candidates, [90, 70, 40]);

        app(RoundProgressionService::class)->afterResultsCalculated($round);

        $this->assertSame('completed', $round->fresh()->status);
        $this->assertSame('qualified', $round->fresh()->candidates()->find($candidates[0]->id)->pivot->status);
        $this->assertSame('qualified', $round->fresh()->candidates()->find($candidates[1]->id)->pivot->status);
        $this->assertSame('eliminated', $round->fresh()->candidates()->find($candidates[2]->id)->pivot->status);
        $nextCandidates = $nextRound->fresh()->candidates()->wherePivot('status', 'eligible')->pluck('candidates.id')->all();
        $this->assertEqualsCanonicalizing([$candidates[0]->id, $candidates[1]->id], $nextCandidates);
    }

    public function test_it_uses_previous_round_results_to_resolve_a_cutoff_tie(): void
    {
        [, $previous, $round, , $candidates] = $this->makeRounds(3);
        $round->update(['candidates_to_advance' => 1]);
        foreach ($candidates as $candidate) {
            $round->candidates()->attach($candidate->id, ['status' => 'eligible']);
        }
        $this->addResults($previous, $candidates, [80, 60, 20]);
        $this->addResults($round, $candidates, [50, 50, 10]);

        app(RoundProgressionService::class)->afterResultsCalculated($round);

        $this->assertSame('completed', $round->fresh()->status);
        $this->assertSame('qualified', $round->fresh()->candidates()->find($candidates[0]->id)->pivot->status);
        $this->assertSame('eliminated', $round->fresh()->candidates()->find($candidates[1]->id)->pivot->status);
    }

    public function test_it_waits_for_organizer_when_cutoff_tie_cannot_be_resolved_and_accepts_exact_manual_choice(): void
    {
        [, $round, $nextRound, , $candidates] = $this->makeRounds(3);
        $round->update(['candidates_to_advance' => 1]);
        $this->addResults($round, $candidates, [50, 50, 10]);

        $service = app(RoundProgressionService::class);
        $service->afterResultsCalculated($round);

        $this->assertSame('waiting_tiebreak', $round->fresh()->status);
        $this->assertSame(2, $round->fresh()->candidates()->wherePivot('status', 'pending_tiebreak')->count());

        $service->resolveTie($round->fresh(), [$candidates[1]->id]);

        $this->assertSame('completed', $round->fresh()->status);
        $this->assertSame('qualified', $round->fresh()->candidates()->find($candidates[1]->id)->pivot->status);
        $eligibleIds = $nextRound->fresh()->candidates()->wherePivot('status', 'eligible')->pluck('candidates.id')->all();
        $this->assertEqualsCanonicalizing([$candidates[1]->id], $eligibleIds);
    }

    public function test_it_qualifies_candidates_independently_inside_each_category(): void
    {
        $election = Election::factory()->create(['has_categories' => true]);
        $round = $this->newRound($election, 1, 1);
        $next = $this->newRound($election, 2, null);
        $cats = Category::factory()->count(2)->create(['election_id' => $election->id]);
        $candidates = collect();
        foreach ($cats as $cat) {
            foreach ([80, 40] as $score) {
                $candidate = Candidate::factory()->approved()->create(['election_id' => $election->id, 'category_id' => $cat->id]);
                $round->candidates()->attach($candidate->id, ['status' => 'eligible']);
                $candidates->push([$candidate, $score]);
            }
        }
        foreach ($candidates as $index => [$candidate, $score]) {
            Result::create(['election_id' => $election->id, 'election_round_id' => $round->id, 'candidate_id' => $candidate->id, 'final_score' => $score, 'rank' => $index + 1]);
        }

        app(RoundProgressionService::class)->afterResultsCalculated($round);

        $this->assertCount(2, $next->fresh()->candidates()->wherePivot('status', 'eligible')->get());
        foreach ($cats as $cat) {
            $this->assertSame(1, $next->fresh()->candidates()->wherePivot('status', 'eligible')->where('category_id', $cat->id)->count());
        }
    }

    public function test_it_uses_an_older_round_when_the_immediately_previous_round_is_still_tied(): void
    {
        $election = Election::factory()->create(['has_categories' => false]);
        $r1 = $this->newRound($election, 1, 2);
        $r2 = $this->newRound($election, 2, 1);
        $r3 = $this->newRound($election, 3, null);
        $candidates = Candidate::factory()->approved()->count(3)->create(['election_id' => $election->id]);
        foreach ($candidates as $candidate) {
            $r1->candidates()->attach($candidate->id, ['status' => 'eligible']);
            $r2->candidates()->attach($candidate->id, ['status' => 'eligible']);
            $r3->candidates()->attach($candidate->id, ['status' => 'eligible']);
        }
        $this->addResults($r1, $candidates, [90, 60, 10]);
        $this->addResults($r2, $candidates, [50, 50, 5]);

        app(RoundProgressionService::class)->afterResultsCalculated($r2);

        $this->assertSame('completed', $r2->fresh()->status);
        $this->assertSame('qualified', $r2->fresh()->candidates()->find($candidates[0]->id)->pivot->status);
        $this->assertSame('eliminated', $r2->fresh()->candidates()->find($candidates[1]->id)->pivot->status);
    }

    public function test_last_round_is_completed_and_keeps_a_final_ranking_without_qualifying_anyone(): void
    {
        $election = Election::factory()->ongoing()->create();
        $round = $this->newRound($election, 1, null);
        $candidates = Candidate::factory()->approved()->count(2)->create(['election_id' => $election->id]);
        foreach ($candidates as $candidate) {
            $round->candidates()->attach($candidate->id, ['status' => 'eligible']);
        }
        $this->addResults($round, $candidates, [80, 20]);

        app(RoundProgressionService::class)->afterResultsCalculated($round);

        $this->assertSame('completed', $round->fresh()->status);
        $this->assertSame('closed', $election->fresh()->status->value);
        $this->assertSame(1, $round->fresh()->candidates()->find($candidates[0]->id)->pivot->rank);
        $this->assertSame(0, $election->rounds()->count() - 1);
    }

    public function test_single_round_draft_uses_the_election_start_and_end_dates(): void
    {
        $start = now()->addDays(2)->startOfMinute();
        $end = now()->addDays(3)->startOfMinute();
        $election = app(ElectionService::class)->createDraft(Organization::factory()->create(), User::factory()->create(), new ElectionDTO(title: 'Election à un tour', startAt: $start, endAt: $end));

        $round = $election->rounds()->firstOrFail();
        $this->assertSame(1, $election->rounds()->count());
        $this->assertEquals($start->timestamp, $round->starts_at->timestamp);
        $this->assertEquals($end->timestamp, $round->ends_at->timestamp);
    }

    public function test_manual_round_start_respects_dates_and_requires_completed_previous_round(): void
    {
        $election = Election::factory()->ongoing()->create();
        $previous = $this->newRound($election, 1, 1);
        $previous->update(['status' => 'active']);
        $round = $this->newRound($election, 2, null);
        $candidates = Candidate::factory()->approved()->count(2)->create(['election_id' => $election->id]);
        foreach ($candidates as $candidate) {
            $round->candidates()->attach($candidate->id, ['status' => 'eligible']);
        }

        try {
            app(ElectionService::class)->startRound($round);
            $this->fail('Le tour ne doit pas démarrer avant la fin du tour précédent.');
        } catch (\DomainException $exception) {
            $this->assertStringContainsString('précédent', $exception->getMessage());
        }

        $previous->update(['status' => 'completed']);
        $round->update(['starts_at' => now()->subMinute(), 'ends_at' => now()->addHour()]);
        app(ElectionService::class)->startRound($round->fresh());
        $this->assertSame('active', $round->fresh()->status);
    }

    public function test_multi_round_draft_persists_each_round_dates_quota_and_auto_advance_setting(): void
    {
        $start1 = now()->addDays(2)->startOfMinute();
        $end1 = now()->addDays(3)->startOfMinute();
        $start2 = now()->addDays(4)->startOfMinute();
        $end2 = now()->addDays(5)->startOfMinute();
        $election = app(ElectionService::class)->createDraft(Organization::factory()->create(), User::factory()->create(), new ElectionDTO(
            title: 'Election multi tours', startAt: $start1, endAt: $end2,
            rounds: [
                ['starts_at' => $start1, 'ends_at' => $end1, 'candidates_to_advance' => 4],
                ['starts_at' => $start2, 'ends_at' => $end2, 'candidates_to_advance' => null],
            ],
            autoAdvanceRounds: true,
        ));

        $rounds = $election->rounds()->get();
        $this->assertCount(2, $rounds);
        $this->assertSame(4, $rounds[0]->candidates_to_advance);
        $this->assertNull($rounds[1]->candidates_to_advance);
        $this->assertEquals($start1->timestamp, $rounds[0]->starts_at->timestamp);
        $this->assertEquals($end2->timestamp, $rounds[1]->ends_at->timestamp);
        $this->assertTrue($election->fresh()->auto_advance_rounds);
    }

    public function test_organizer_can_change_candidates_to_advance_for_a_non_final_round(): void
    {
        $election = Election::factory()->create();
        $round = $this->newRound($election, 1, 2);
        $this->newRound($election, 2, null);

        $round->update(['candidates_to_advance' => 5]);

        $this->assertSame(5, $round->fresh()->candidates_to_advance);
    }

    public function test_vote_is_attached_to_active_round_and_candidate_list_uses_only_eligible_candidates(): void
    {
        Queue::fake();
        Event::fake();
        $election = Election::factory()->ongoing()->create(['max_votes_per_user' => 1]);
        $round = $this->newRound($election, 1, 1);
        $round->update(['status' => 'active']);
        $qualified = Candidate::factory()->approved()->create(['election_id' => $election->id]);
        $eliminated = Candidate::factory()->approved()->create(['election_id' => $election->id]);
        $round->candidates()->attach($qualified->id, ['status' => 'eligible']);
        $round->candidates()->attach($eliminated->id, ['status' => 'eliminated']);
        $elector = Elector::factory()->create(['election_id' => $election->id]);
        $session = VoterSession::create(['uuid' => (string) Str::uuid(), 'election_id' => $election->id, 'elector_id' => $elector->id, 'ip_address' => '127.0.0.1', 'session_token' => Str::random(40), 'started_at' => now(), 'status' => 'active']);

        $this->assertEquals([$qualified->id], $election->fresh()->getCandidatesForCurrentRound()->pluck('id')->all());
        $vote = app(VotingService::class)->submitVote($elector, $election->fresh(), $session, new VoteDTO(items: [['candidate_id' => $qualified->uuid]], idempotencyKey: (string) Str::uuid(), ipAddress: '127.0.0.1'));

        $this->assertSame($round->id, $vote->fresh()->election_round_id);
        $this->assertSame(1, $elector->votes()->where('election_round_id', $round->id)->count());
        $this->assertSame(0, $elector->votes()->whereNull('election_round_id')->count());
    }

    private function newRound(Election $election, int $number, ?int $advance): ElectionRound
    {
        return ElectionRound::create(['uuid' => (string) Str::uuid(), 'election_id' => $election->id, 'round_number' => $number, 'candidates_to_advance' => $advance, 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour(), 'status' => $number === 1 ? 'completed' : 'scheduled']);
    }

    private function makeRounds(int $candidateCount): array
    {
        $election = Election::factory()->create(['has_categories' => false]);
        $round1 = ElectionRound::create([
            'election_id' => $election->id,
            'round_number' => 1,
            'candidates_to_advance' => 2,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDay(),
            'status' => 'completed',
        ]);
        $round2 = ElectionRound::create([
            'election_id' => $election->id,
            'round_number' => 2,
            'candidates_to_advance' => null,
            'starts_at' => now()->addDays(2),
            'ends_at' => now()->addDays(3),
            'status' => 'scheduled',
        ]);
        $round3 = ElectionRound::create([
            'election_id' => $election->id,
            'round_number' => 3,
            'candidates_to_advance' => null,
            'starts_at' => now()->addDays(4),
            'ends_at' => now()->addDays(5),
            'status' => 'scheduled',
        ]);
        $candidates = Candidate::factory()->count($candidateCount)->create(['election_id' => $election->id]);
        foreach ($candidates as $candidate) {
            $round1->candidates()->attach($candidate->id, ['status' => 'eligible']);
        }

        return [$election, $round1, $round2, $round3, $candidates];
    }

    private function addResults(ElectionRound $round, $candidates, array $scores): void
    {
        foreach ($candidates as $index => $candidate) {
            Result::create([
                'election_id' => $round->election_id,
                'election_round_id' => $round->id,
                'candidate_id' => $candidate->id,
                'final_score' => $scores[$index],
                'rank' => $index + 1,
            ]);
        }
    }
}
