<?php

namespace App\Http\Controllers\Api\V1\Results;

use App\Events\LiveResultsUpdated;
use App\Http\Controllers\Api\V1\BaseApiController;
use App\Jobs\CalculateElectionResults;
use App\Jobs\ExportResultsJob;
use App\Models\Candidate;
use App\Models\Election;
use App\Services\ResultService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ResultController extends BaseApiController
{
    protected ResultService $resultService;

    public function __construct(ResultService $resultService)
    {
        $this->resultService = $resultService;
    }

    /**
     * @OA\Get(
     *     path="/api/v1/elections/{election}/results/live",
     *     summary="Get live results",
     *     tags={"Results"},
     *
     *     @OA\Parameter(
     *         name="election",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Live results"
     *     )
     * )
     */
    public function live(Election $election): JsonResponse
    {
        $this->authorize('viewLiveResults', $election);

        // Les résultats temps réel sont une agrégation provisoire des votes
        // complétés. Ils ne doivent pas dépendre de la table `results`, qui
        // contient les calculs définitifs produits après la clôture.
        $results = LiveResultsUpdated::computeScores($election);

        return $this->success($results);
    }

    /**
     * @OA\Get(
     *     path="/api/v1/elections/{election}/results/final",
     *     summary="Get final results",
     *     tags={"Results"},
     *
     *     @OA\Parameter(
     *         name="election",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Final results"
     *     )
     * )
     */
    public function final(Election $election): JsonResponse
    {
        $this->authorize('viewResults', $election);

        if ($election->status->value !== 'closed' && ! $election->public_results) {
            return $this->error('Results are not yet available', null, 403);
        }

        $latestSnapshot = $election->resultSnapshots()->latest()->first();

        if (! $latestSnapshot) {
            return $this->error('Results not calculated yet', null, 404);
        }

        $snapshot = $latestSnapshot->snapshot;
        $results = $snapshot['results'] ?? $snapshot;
        $candidateUuidsById = Candidate::where('election_id', $election->id)->pluck('uuid', 'id');
        $irv = isset($snapshot['irv']) && is_array($snapshot['irv'])
            ? $this->withCandidateUuidsInIrv($snapshot['irv'], $candidateUuidsById->all())
            : null;
        $irvByCategory = collect($snapshot['irv_by_category'] ?? [])->map(function (array $categoryIrv) use ($candidateUuidsById) {
            return [
                ...$categoryIrv,
                ...$this->withCandidateUuidsInIrv($categoryIrv, $candidateUuidsById->all()),
            ];
        })->all();

        return $this->success([
            'election_uuid' => $election->uuid,
            'title' => $election->title,
            'status' => $election->status->value,
            'total_votes' => $election->total_votes,
            'participation_rate' => $election->getParticipationRate(),
            'results' => $this->withCandidateUuids($results),
            'irv' => $irv,
            'irv_by_category' => $irvByCategory,
            'calculated_at' => $latestSnapshot->created_at->toIso8601String(),
        ]);
    }

    /**
     * Les snapshots calculés avant l'ajout de candidate_uuid au job de
     * calcul n'ont que candidate_id — on le résout à la lecture plutôt que
     * de dépendre d'un recalcul manuel de chaque élection historique.
     */
    private function withCandidateUuids(array $results): array
    {
        $missingIds = collect($results)
            ->filter(fn ($r) => empty($r['candidate_uuid'] ?? null) && ! empty($r['candidate_id'] ?? null))
            ->pluck('candidate_id');

        if ($missingIds->isEmpty()) {
            return $results;
        }

        $uuidsById = Candidate::whereIn('id', $missingIds)->pluck('uuid', 'id');

        return collect($results)->map(function ($r) use ($uuidsById) {
            if (empty($r['candidate_uuid'] ?? null) && ! empty($r['candidate_id'] ?? null)) {
                $r['candidate_uuid'] = $uuidsById[$r['candidate_id']] ?? null;
            }

            return $r;
        })->all();
    }

    private function withCandidateUuidsInIrv(array $irv, array $candidateUuidsById): array
    {
        $mapCandidateId = fn ($candidateId) => $candidateUuidsById[$candidateId] ?? $candidateId;

        if (isset($irv['winner_candidate_id'])) {
            $irv['winner_candidate_uuid'] = $mapCandidateId($irv['winner_candidate_id']);
        }

        if (isset($irv['first_choice_counts'])) {
            $irv['first_choice_counts_by_candidate_uuid'] = collect($irv['first_choice_counts'])
                ->mapWithKeys(fn ($count, $candidateId) => [$mapCandidateId($candidateId) => $count])
                ->all();
        }

        foreach ($irv['rounds'] ?? [] as &$round) {
            if (isset($round['counts'])) {
                $round['counts_by_candidate_uuid'] = collect($round['counts'])
                    ->mapWithKeys(fn ($count, $candidateId) => [$mapCandidateId($candidateId) => $count])
                    ->all();
            }

            foreach (['eliminated', 'majority_reached_by'] as $field) {
                if (! empty($round[$field])) {
                    $round[$field.'_uuid'] = $mapCandidateId($round[$field]);
                }
            }

            if (isset($round['tie_break'])) {
                $round['tie_break'] = $this->withCandidateUuidsInTieBreak($round['tie_break'], $mapCandidateId);
            }
        }
        unset($round);

        if (isset($irv['final_tie_break'])) {
            $irv['final_tie_break'] = $this->withCandidateUuidsInTieBreak($irv['final_tie_break'], $mapCandidateId);
        }

        return $irv;
    }

    private function withCandidateUuidsInTieBreak(array $tieBreak, callable $mapCandidateId): array
    {
        if (isset($tieBreak['candidates_considered'])) {
            $tieBreak['candidate_uuids_considered'] = array_map($mapCandidateId, $tieBreak['candidates_considered']);
        }

        foreach (['chosen', 'winner', 'loser'] as $field) {
            if (isset($tieBreak[$field])) {
                $tieBreak[$field.'_uuid'] = $mapCandidateId($tieBreak[$field]);
            }
        }

        return $tieBreak;
    }

    /**
     * @OA\Post(
     *     path="/api/v1/elections/{election}/results/calculate",
     *     summary="Calculate election results",
     *     tags={"Results"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Response(
     *         response=202,
     *         description="Calculation started"
     *     )
     * )
     */
    public function calculate(Election $election): JsonResponse
    {
        $this->authorize('update', $election);

        if ($election->status->value !== 'closed') {
            return $this->error('Results can only be calculated for closed elections', null, 400);
        }

        dispatch(new CalculateElectionResults($election));

        return $this->accepted(null, 'Result calculation started');
    }

    /**
     * @OA\Get(
     *     path="/api/v1/elections/{election}/results/export",
     *     summary="Export results",
     *     tags={"Results"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="format",
     *         in="query",
     *         required=false,
     *
     *         @OA\Schema(type="string", enum={"csv", "excel", "pdf"})
     *     ),
     *
     *     @OA\Response(
     *         response=202,
     *         description="Export started"
     *     )
     * )
     */
    public function export(Request $request, Election $election): JsonResponse
    {
        $this->authorize('viewResults', $election);

        $format = $request->get('format', 'excel');

        $exportJob = dispatch(new ExportResultsJob($election, Auth::user(), $format));

        return $this->accepted([
            'job_id' => $exportJob->job->getJobId(),
        ], 'Export started. You will receive a notification when ready.');
    }
}
