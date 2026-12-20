<?php

namespace App\Events;

use App\Models\Election;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

/**
 * Broadcasté après chaque vote dans une élection avec real_time_results = true.
 *
 * Canal public : election.{uuid}.live
 * → reçu par tous les visiteurs de la page de vote en temps réel
 *
 * Payload : scores par candidat recalculés à chaud (sans passer par ResultService
 * complet qui est lourd — on fait une agrégation légère directement en SQL).
 */
class LiveResultsUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Election $election) {}

    public function broadcastOn(): array
    {
        if (! $this->election->public_results) {
            // Une élection dont les résultats ne sont pas publics ne doit
            // jamais exposer ses scores via un canal WebSocket public.
            return [new PrivateChannel("election.{$this->election->uuid}.live")];
        }

        return [
            // Canal public uniquement lorsque l'organisateur publie les résultats.
            new Channel("election.{$this->election->uuid}.live"),
        ];
    }

    public function broadcastWith(): array
    {
        $round = $this->election->activeRound;
        $totalVotes = $this->sumTotalQuantity();

        // Agrégation légère par candidat selon le vote_type
        $scores = $this->computeLiveScores($totalVotes);

        return [
            'election_uuid' => $this->election->uuid,
            'round_uuid' => $round?->uuid,
            'total_votes' => $totalVotes,
            'scores' => $scores,
            'updated_at' => now()->toIso8601String(),
        ];
    }

    public function broadcastAs(): string
    {
        return 'results.live';
    }

    private function sumTotalQuantity(): int
    {
        $query = DB::table('vote_items')
            ->join('votes', 'vote_items.vote_id', '=', 'votes.id')
            ->where('votes.election_id', $this->election->id)
            ->where('votes.status', 'completed');
        $round = $this->election->activeRound;
        if ($round) {
            $query->where('votes.election_round_id', $round->id);
        }

        // Pour ranked, chaque bulletin a une ligne vote_items par candidat classé
        // (donc N lignes pour un bulletin classant N candidats) — sommer quantity
        // sur toutes ces lignes surcompterait. Le nombre de bulletins réel est le
        // nombre de 1ers choix (chaque bulletin a exactement un rang 1).
        if ($this->election->vote_type->value === 'ranked') {
            $query->where('vote_items.rank_position', 1);
        }

        return (int) $query->sum('vote_items.quantity');
    }

    /**
     * Calcul léger des scores en temps réel.
     * Intentionnellement simplifié — pas de pondération jury (trop lourd à chaque vote).
     * Le jury_weight est appliqué lors du calcul final des résultats.
     */
    private function computeLiveScores(int $totalVotes): array
    {
        $voteType = $this->election->vote_type->value;

        if ($voteType === 'ranked') {
            return $this->computeLiveRankedScores($totalVotes);
        }

        $rows = DB::table('candidates')
            ->leftJoin('categories', 'candidates.category_id', '=', 'categories.id')
            ->leftJoin('vote_items', 'candidates.id', '=', 'vote_items.candidate_id')
            ->leftJoin('votes', function ($join) {
                $join->on('vote_items.vote_id', '=', 'votes.id')
                    ->where('votes.election_id', $this->election->id)
                    ->where('votes.status', 'completed');
                if ($round = $this->election->activeRound) {
                    $join->where('votes.election_round_id', $round->id);
                }
            })
            ->where('candidates.election_id', $this->election->id)
            ->where('candidates.status', 'approved')
            ->select(
                'candidates.uuid as candidate_uuid',
                'candidates.full_name',
                'candidates.photo',
                'categories.uuid as category_uuid',
                'categories.name as category_name',
                DB::raw('COALESCE(SUM(CASE WHEN votes.id IS NOT NULL THEN vote_items.quantity ELSE 0 END), 0) as vote_count'),
                DB::raw('AVG(CASE WHEN votes.id IS NOT NULL THEN vote_items.score ELSE NULL END) as avg_score'),
            )
            ->groupBy(
                'candidates.uuid',
                'candidates.full_name',
                'candidates.photo',
                'categories.uuid',
                'categories.name',
            )
            ->orderByDesc($voteType === 'score' ? 'avg_score' : 'vote_count')
            ->get();

        $groups = $this->election->has_categories
            ? $rows->groupBy(fn ($row) => $row->category_uuid ?? 'uncategorized')
            : collect(['all' => $rows]);
        $scores = [];

        foreach ($groups as $groupRows) {
            $categoryTotal = $this->election->has_categories ? (int) $groupRows->sum('vote_count') : $totalVotes;
            foreach ($groupRows->values() as $index => $row) {
                $score = match ($voteType) {
                    'score' => round((float) $row->avg_score, 2),
                    default => (int) $row->vote_count,
                };
                $percentage = $categoryTotal > 0 ? round(($row->vote_count / $categoryTotal) * 100, 1) : 0;
                $rank = $index + 1;

                $scores[] = [
                    'candidate_uuid' => $row->candidate_uuid,
                    'full_name' => $row->full_name,
                    'photo' => $row->photo,
                    'category_uuid' => $row->category_uuid,
                    'category_name' => $row->category_name,
                    'vote_count' => (int) $row->vote_count,
                    'score' => $score,
                    'percentage' => $percentage,
                    'rank' => $rank,
                    'rank_label' => $this->rankLabel($rank),
                ];
            }
        }

        return $scores;
    }

    /**
     * Approximation live pour ranked : classement par nombre de 1ers choix
     * uniquement (PAS un IRV complet — les transferts de voix ne sont
     * calculés qu'à la clôture par IrvTabulationService). Le frontend doit
     * afficher un badge "classement provisoire" pour ce vote_type.
     */
    private function computeLiveRankedScores(int $totalVotes): array
    {
        $rows = DB::table('vote_items')
            ->join('votes', 'vote_items.vote_id', '=', 'votes.id')
            ->join('candidates', 'vote_items.candidate_id', '=', 'candidates.id')
            ->where('votes.election_id', $this->election->id)
            ->where('votes.status', 'completed')
            ->when($this->election->activeRound, fn ($query, $round) => $query->where('votes.election_round_id', $round->id))
            ->select(
                'vote_items.vote_id',
                'candidates.uuid as candidate_uuid',
                'candidates.full_name',
                'candidates.photo',
                'candidates.category_id',
                'vote_items.rank_position',
                'vote_items.quantity',
            )
            ->get();

        $ballotGroups = $rows->groupBy(fn ($row) => $row->vote_id.'|'.($this->election->has_categories ? ($row->category_id ?? 'uncategorized') : 'all'));
        $categoryGroups = $ballotGroups
            ->map(fn ($items) => $items->sortBy('rank_position')->first())
            ->groupBy(fn ($row) => $this->election->has_categories ? ($row->category_id ?? 'uncategorized') : 'all');
        $candidates = $this->election->candidates()->approved()->with('category')->get();
        $candidateGroups = $this->election->has_categories
            ? $candidates->groupBy(fn ($candidate) => $candidate->category_id ?? 'uncategorized')
            : collect(['all' => $candidates]);
        $scores = [];

        foreach ($candidateGroups as $groupKey => $groupCandidates) {
            $ballotsByCandidate = ($categoryGroups->get($groupKey, collect()))->groupBy('candidate_uuid');
            $counts = $groupCandidates->map(function ($candidate) use ($ballotsByCandidate) {
                return (object) [
                    'candidate_uuid' => $candidate->uuid,
                    'full_name' => $candidate->full_name,
                    'photo' => $candidate->photo,
                    'category_id' => $candidate->category_id,
                    'category_uuid' => $candidate->category?->uuid,
                    'category_name' => $candidate->category?->name,
                    'vote_count' => (int) ($ballotsByCandidate->get($candidate->uuid, collect())->sum('quantity')),
                ];
            })->sortByDesc('vote_count')->values();
            $categoryTotal = (int) $counts->sum('vote_count');

            foreach ($counts as $index => $row) {
                $percentage = $categoryTotal > 0 ? round(($row->vote_count / $categoryTotal) * 100, 1) : 0;
                $rank = $index + 1;
                $scores[] = [
                    'candidate_uuid' => $row->candidate_uuid,
                    'full_name' => $row->full_name,
                    'photo' => $row->photo,
                    'category_uuid' => $row->category_uuid,
                    'category_name' => $row->category_name,
                    'vote_count' => $row->vote_count,
                    'score' => $percentage,
                    'percentage' => $percentage,
                    'rank' => $rank,
                    'rank_label' => $this->rankLabel($rank),
                ];
            }
        }

        return $scores;
    }

    private function rankLabel(int $rank): string
    {
        return match ($rank) {
            1 => '1er',
            2 => '2ème',
            3 => '3ème',
            default => $rank.'ème',
        };
    }

    public static function computeScores(Election $election): array
    {
        // Doit utiliser la même définition de "total" que broadcastWith()
        // (somme de quantity, pas un COUNT de lignes votes) — sinon les votes
        // payants achetés en bloc (quantity > 1) faussent le pourcentage
        // (candidat à quantity=5 sur un total de 1 "vote" = 500%).
        $instance = new self($election);
        $totalVotes = $instance->sumTotalQuantity();

        return [
            'total_votes' => $totalVotes,
            'round_uuid' => $election->activeRound?->uuid,
            'scores' => $instance->computeLiveScores($totalVotes),
        ];
    }
}
