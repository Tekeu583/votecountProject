<?php

namespace App\Services;

use App\Events\ElectionEnded;
use App\Models\ElectionRound;
use Illuminate\Support\Facades\DB;

class RoundProgressionService
{
    public function afterResultsCalculated(ElectionRound $round): void
    {
        DB::transaction(function () use ($round): void {
            $round->refresh();
            $results = $round->results()->with('candidate')->orderBy('rank')->get();
            foreach ($results as $result) {
                $round->candidates()->updateExistingPivot($result->candidate_id, ['rank' => $result->rank]);
            }

            $round->results_calculated_at = now();
            $lastRound = $round->election->rounds()->max('round_number');
            if ($round->round_number >= $lastRound) {
                $round->status = 'completed';
                $round->save();
                $round->election->close();
                event(new ElectionEnded($round->election));

                return;
            }

            $nextRound = $round->election->rounds()->where('round_number', $round->round_number + 1)->firstOrFail();
            $groups = $round->election->has_categories
                ? $results->groupBy(fn ($result) => $result->candidate->category_id ?? 'uncategorized')
                : collect(['all' => $results]);
            $needsOrganizer = false;

            foreach ($groups as $group) {
                $ordered = $group->sortByDesc('final_score')->values();
                $advanceCount = min((int) $round->candidates_to_advance, $ordered->count());
                if ($advanceCount === 0) {
                    continue;
                }

                $cutoffScore = (float) $ordered[$advanceCount - 1]->final_score;
                $qualified = $ordered->filter(fn ($result) => (float) $result->final_score > $cutoffScore);
                $tied = $ordered->filter(fn ($result) => (float) $result->final_score === $cutoffScore);
                $slotsForTie = $advanceCount - $qualified->count();
                $selectedTieIds = $tied->count() <= $slotsForTie
                    ? $tied->pluck('candidate_id')->all()
                    : $this->resolveByPreviousRounds($tied->pluck('candidate_id')->all(), $slotsForTie, $round);

                $selectedIds = array_merge($qualified->pluck('candidate_id')->all(), $selectedTieIds ?? []);
                foreach ($group as $result) {
                    $isSelected = in_array($result->candidate_id, $selectedIds, true);
                    $isPendingTie = $selectedTieIds === null && $tied->contains('candidate_id', $result->candidate_id);
                    $status = $isPendingTie ? 'pending_tiebreak' : ($isSelected ? 'qualified' : 'eliminated');
                    $round->candidates()->updateExistingPivot($result->candidate_id, ['status' => $status]);
                    if ($isSelected) {
                        $nextRound->candidates()->syncWithoutDetaching([
                            $result->candidate_id => ['status' => 'eligible'],
                        ]);
                    }
                }

                if ($selectedTieIds === null) {
                    $needsOrganizer = true;
                }
            }

            $round->status = $needsOrganizer ? 'waiting_tiebreak' : 'completed';
            $round->save();
        });
    }

    public function resolveTie(ElectionRound $round, array $selectedCandidateIds): void
    {
        DB::transaction(function () use ($round, $selectedCandidateIds): void {
            $pending = $round->candidates()->wherePivot('status', 'pending_tiebreak')->get();
            if ($pending->isEmpty()) {
                throw new \DomainException('Ce tour ne contient aucune égalité à départager.');
            }

            $selectedCandidateIds = array_values(array_unique(array_map('intval', $selectedCandidateIds)));
            $pendingByGroup = $round->election->has_categories
                ? $pending->groupBy(fn ($candidate) => $candidate->category_id ?? 'uncategorized')
                : collect(['all' => $pending]);
            $qualifiedByGroup = $round->candidates()->wherePivot('status', 'qualified')->get()
                ->groupBy(fn ($candidate) => $round->election->has_categories ? ($candidate->category_id ?? 'uncategorized') : 'all');
            $allPendingIds = [];
            $requiredIds = [];

            foreach ($pendingByGroup as $groupKey => $group) {
                $allPendingIds = array_merge($allPendingIds, $group->pluck('id')->all());
                $requiredCount = max(0, (int) $round->candidates_to_advance - $qualifiedByGroup->get($groupKey, collect())->count());
                if ($requiredCount > $group->count()) {
                    throw new \DomainException('Le nombre de places à attribuer est incohérent.');
                }

                $groupSelected = array_values(array_intersect($selectedCandidateIds, $group->pluck('id')->all()));
                if (count($groupSelected) !== $requiredCount) {
                    throw new \DomainException('Choisissez exactement le nombre de candidats requis dans chaque groupe.');
                }
                $requiredIds = array_merge($requiredIds, $groupSelected);
            }

            if (array_diff($selectedCandidateIds, $allPendingIds) !== []) {
                throw new \DomainException('Un candidat sélectionné ne fait pas partie des candidats à départager.');
            }

            $nextRound = $round->election->rounds()->where('round_number', $round->round_number + 1)->firstOrFail();
            foreach ($allPendingIds as $candidateId) {
                $selected = in_array($candidateId, $requiredIds, true);
                $round->candidates()->updateExistingPivot($candidateId, ['status' => $selected ? 'qualified' : 'eliminated']);
                if ($selected) {
                    $nextRound->candidates()->syncWithoutDetaching([$candidateId => ['status' => 'eligible']]);
                }
            }

            $round->update(['status' => 'completed']);
        });
    }

    private function resolveByPreviousRounds(array $candidateIds, int $slots, ElectionRound $round): ?array
    {
        $previous = $round->previousRound();
        if (! $previous || $slots <= 0) {
            return null;
        }

        $results = $previous->results()
            ->whereIn('candidate_id', $candidateIds)
            ->get(['candidate_id', 'final_score']);
        if ($results->count() !== count($candidateIds)) {
            return $this->resolveByPreviousRounds($candidateIds, $slots, $previous);
        }

        $groups = $results->groupBy(fn ($result) => (string) $result->final_score)
            ->sortByDesc(fn ($group, $score) => (float) $score);
        $selected = [];
        $remaining = $slots;

        foreach ($groups as $group) {
            if ($group->count() <= $remaining) {
                $selected = array_merge($selected, $group->pluck('candidate_id')->all());
                $remaining -= $group->count();
                if ($remaining === 0) {
                    return $selected;
                }

                continue;
            }

            $olderSelection = $this->resolveByPreviousRounds($group->pluck('candidate_id')->all(), $remaining, $previous);
            return $olderSelection === null ? null : array_merge($selected, $olderSelection);
        }

        return count($selected) === $slots ? $selected : null;
    }
}
