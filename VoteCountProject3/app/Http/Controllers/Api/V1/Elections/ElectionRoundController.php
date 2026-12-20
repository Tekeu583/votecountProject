<?php

namespace App\Http\Controllers\Api\V1\Elections;

use App\Http\Controllers\Api\V1\BaseApiController;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\ElectionRound;
use App\Services\ElectionService;
use App\Services\RoundProgressionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ElectionRoundController extends BaseApiController
{
    public function __construct(
        private readonly ElectionService $electionService,
        private readonly RoundProgressionService $roundProgressionService,
    ) {}

    public function index(Election $election): JsonResponse
    {
        $this->authorize('view', $election);

        return $this->success($election->rounds()->with(['candidates.category', 'results.candidate'])->get()->map(
            fn (ElectionRound $round) => $this->serializeRound($round)
        ));
    }

    public function update(Request $request, Election $election, ElectionRound $round): JsonResponse
    {
        $this->authorize('update', $election);
        if ($round->election_id !== $election->id) {
            return $this->notFound('Tour introuvable pour cette élection.');
        }
        if ($round->round_number === $election->rounds()->max('round_number')) {
            return $this->error('Le dernier tour ne qualifie personne pour un autre tour.', null, 422);
        }
        if (! in_array($round->status, ['scheduled', 'waiting_tiebreak'], true)) {
            return $this->error('Le nombre de qualifiés ne peut être modifié que pour un tour en attente.', null, 422);
        }

        $data = $request->validate([
            'candidates_to_advance' => ['required', 'integer', 'min:1', 'max:500'],
        ]);
        $round->update($data);

        return $this->success($this->serializeRound($round->fresh(['candidates.category', 'results.candidate'])));
    }

    public function start(Election $election, ElectionRound $round): JsonResponse
    {
        $this->authorize('update', $election);
        if ($round->election_id !== $election->id) {
            return $this->notFound('Tour introuvable pour cette élection.');
        }

        try {
            $this->electionService->startRound($round);
        } catch (\DomainException $exception) {
            return $this->error($exception->getMessage(), null, 422);
        }

        return $this->success($this->serializeRound($round->fresh()), 'Tour démarré.');
    }

    public function resolveTie(Request $request, Election $election, ElectionRound $round): JsonResponse
    {
        $this->authorize('update', $election);
        if ($round->election_id !== $election->id) {
            return $this->notFound('Tour introuvable pour cette élection.');
        }

        $data = $request->validate([
            'selected_candidate_uuids' => ['required', 'array', 'min:1'],
            'selected_candidate_uuids.*' => ['required', 'uuid'],
        ]);
        $candidates = Candidate::where('election_id', $election->id)
            ->whereIn('uuid', $data['selected_candidate_uuids'])
            ->get(['id', 'uuid']);

        try {
            $this->roundProgressionService->resolveTie($round, $candidates->pluck('id')->all());
        } catch (\DomainException $exception) {
            return $this->error($exception->getMessage(), null, 422);
        }

        return $this->success($this->serializeRound($round->fresh(['candidates.category', 'results.candidate'])), 'Égalité départagée.');
    }

    private function serializeRound(ElectionRound $round): array
    {
        $pendingCandidates = $round->candidates
            ->filter(fn (Candidate $candidate) => $candidate->pivot->status === 'pending_tiebreak')
            ->values();

        return [
            'uuid' => $round->uuid,
            'round_number' => $round->round_number,
            'candidates_to_advance' => $round->candidates_to_advance,
            'starts_at' => $round->starts_at?->toIso8601String(),
            'ends_at' => $round->ends_at?->toIso8601String(),
            'status' => $round->status,
            'results_calculated_at' => $round->results_calculated_at?->toIso8601String(),
            'pending_tie_candidates' => $pendingCandidates->map(fn (Candidate $candidate) => [
                'uuid' => $candidate->uuid,
                'full_name' => $candidate->full_name,
                'category_uuid' => $candidate->category?->uuid,
                'category_name' => $candidate->category?->name,
            ])->all(),
        ];
    }
}
