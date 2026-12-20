<?php

namespace App\Models;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ElectionRound extends Model
{
    use HasFactory, HasUuid;

    protected $fillable = [
        'uuid',
        'election_id',
        'round_number',
        'candidates_to_advance',
        'starts_at',
        'ends_at',
        'status',
        'results_calculated_at',
    ];

    protected $casts = [
        'round_number' => 'integer',
        'candidates_to_advance' => 'integer',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'results_calculated_at' => 'datetime',
    ];

    public function election(): BelongsTo
    {
        return $this->belongsTo(Election::class);
    }

    public function candidates(): BelongsToMany
    {
        return $this->belongsToMany(Candidate::class, 'election_round_candidates')
            ->withPivot(['status', 'rank', 'selection_method', 'selected_at'])
            ->withTimestamps();
    }

    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class);
    }

    public function results(): HasMany
    {
        return $this->hasMany(Result::class);
    }

    public function previousRound(): ?self
    {
        if ($this->round_number <= 1) {
            return null;
        }

        return $this->election->rounds()->where('round_number', $this->round_number - 1)->first();
    }
}
