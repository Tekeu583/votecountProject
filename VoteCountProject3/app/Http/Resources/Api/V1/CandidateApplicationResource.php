<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class CandidateApplicationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'full_name' => $this->full_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'gender' => $this->gender,
            'photo' => $this->photo ? Storage::url($this->photo) : null,
            'has_identity_document' => (bool) $this->identity_document,
            'manifesto' => $this->manifesto,
            'slogan' => $this->slogan,
            'bio' => $this->bio,
            'application_status' => $this->application_status,
            'category_confirmation_status' => $this->category_confirmation_status,
            'category' => $this->whenLoaded('category', fn () => $this->category ? [
                'uuid' => $this->category->uuid,
                'name' => $this->category->name,
            ] : null),
            'proposed_category' => $this->whenLoaded('proposedCategory', fn () => $this->proposedCategory ? [
                'uuid' => $this->proposedCategory->uuid,
                'name' => $this->proposedCategory->name,
            ] : null),
            'status_label' => $this->status_label,
            'rejection_reason' => $this->rejection_reason,
            'submitted_at' => $this->created_at?->toIso8601String(),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'rejected_at' => $this->rejected_at?->toIso8601String(),
            'election' => $this->whenLoaded('election', fn () => [
                'uuid' => $this->election->uuid,
                'title' => $this->election->title,
                'has_categories' => $this->election->has_categories,
            ]),
        ];
    }
}
