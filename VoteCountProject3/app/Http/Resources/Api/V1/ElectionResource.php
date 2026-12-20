<?php

namespace App\Http\Resources\Api\V1;

use App\Http\Resources\Api\V1\CandidateResource;
use App\Http\Resources\Api\V1\OrganizationResource;
use App\Http\Resources\Api\V1\UserResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ElectionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'title' => $this->title,
            'slug' => $this->slug,
            'short_description' => $this->short_description,
            'description' => $this->description,
            'banner' => $this->banner ? asset('storage/' . $this->banner) : null,
            'thumbnail' => $this->thumbnail ? asset('storage/' . $this->thumbnail) : null,

            'election_mode' => $this->election_mode,
            'voter_code' => $this->when(
                $request->attributes->get('expose_voter_code') === true
                    || ($request->user()
                        && $this->relationLoaded('organization')
                        && $this->organization
                        && $this->organization->users()
                        ->where('user_id', $request->user()->id)
                        ->wherePivot('status', 'active')
                        ->exists()),
                $this->voter_code
            ),

            'vote_type' => $this->vote_type->value,
            'vote_type_label' => $this->vote_type->label(),
            'visibility_type' => $this->visibility_type,
            'payment_type' => $this->payment_type,
            'verification_mode' => $this->verification_mode,
            'has_categories' => $this->has_categories,
            'auto_advance_rounds' => $this->auto_advance_rounds,
            'rounds' => $this->whenLoaded('rounds', fn () => $this->rounds->map(fn ($round) => [
                'uuid' => $round->uuid,
                'round_number' => $round->round_number,
                'candidates_to_advance' => $round->candidates_to_advance,
                'starts_at' => $round->starts_at?->toIso8601String(),
                'ends_at' => $round->ends_at?->toIso8601String(),
                'status' => $round->status,
                'results_calculated_at' => $round->results_calculated_at?->toIso8601String(),
            ])),
            'current_round' => $this->whenLoaded('activeRound', fn () => $this->activeRound ? [
                'uuid' => $this->activeRound->uuid,
                'round_number' => $this->activeRound->round_number,
                'starts_at' => $this->activeRound->starts_at?->toIso8601String(),
                'ends_at' => $this->activeRound->ends_at?->toIso8601String(),
                'status' => $this->activeRound->status,
            ] : null),

            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'is_votable' => $this->is_votable,
            'is_editable' => $this->is_editable,

            'start_at' => $this->start_at?->toIso8601String(),
            'end_at' => $this->end_at?->toIso8601String(),
            'published_at' => $this->published_at?->toIso8601String(),

            'max_votes_per_user' => $this->max_votes_per_user,
            'max_choices' => $this->max_choices,
            'ranking_enabled' => $this->ranking_enabled,
            'otp_required' => $this->otp_required,
            'public_results' => $this->public_results,
            'real_time_results' => $this->real_time_results,
            'allow_guest_vote' => $this->allow_guest_vote,

            'vote_price' => $this->vote_price,
            'currency' => $this->currency,

            // ── Vote pondéré (vote_type = weighted) ──────────────
            'public_weight' => $this->when($this->vote_type->value === 'weighted', $this->public_weight),
            'jury_weight' => $this->when($this->vote_type->value === 'weighted', $this->jury_weight),

            // ── Phase de candidature
            'accepts_candidates'    => $this->accepts_candidates,
            'candidacy_start_at'    => $this->candidacy_start_at?->toIso8601String(),
            'candidacy_end_at'      => $this->candidacy_end_at?->toIso8601String(),
            'max_candidates'        => $this->max_candidates,
            'is_open_for_candidacy' => $this->is_open_for_candidacy,

            'statistics' => [
                'total_votes' => $this->total_votes,
                'total_electors'      => $this->needsElectorList()
                    ? ($this->electors_count ?? 0)
                    : null,
                'participation_rate'  => $this->needsElectorList()
                    ? $this->getParticipationRate()
                    : null,
                'total_revenue' => $this->total_revenue,
                'remaining_time' => $this->remaining_time,
                'progress_percentage' => $this->progress_percentage,
            ],

            'candidates_count' => $this->candidates_count ?? 0,
            'electors_count' => $this->electors_count ?? 0,

            'organization' => $this->whenLoaded(
                'organization',
                fn () => new OrganizationResource($this->organization)
            ),
            'creator' => $this->whenLoaded(
                'creator',
                fn () => new UserResource($this->creator)
            ),
            'candidates' => CandidateResource::collection(
                $this->whenLoaded('candidates')
            ),

            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
