<?php

namespace App\Services;

use App\DTOs\ElectionDTO;
use App\Enums\ElectionStatus;
use App\Events\ElectionEnded;
use App\Events\ElectionPublished;
use App\Events\ElectionStarted;
use App\Exceptions\ElectionException;
use App\Jobs\CalculateElectionResults;
use App\Models\Election;
use App\Models\ElectionRound;
use App\Models\Organization;
use App\Models\User;
use App\Repositories\Contracts\ElectionRepositoryInterface;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ElectionService
{
    protected ElectionRepositoryInterface $electionRepository;

    public function __construct(ElectionRepositoryInterface $electionRepository)
    {
        $this->electionRepository = $electionRepository;
    }

    //Délègue getPublicElections au repository.
    // Appelée par ElectionController::publicIndex() à la place de Election::query() direct.
    public function getPublicElections(Request $request): LengthAwarePaginator
    {
        return $this->electionRepository->getPublicElections($request);
    }

    //Délègue getOpenForCandidacy au repository.
    // Appelée par ElectionController::openForCandidacy() à la place de Election::query() direct.
    public function getOpenForCandidacy(Request $request): LengthAwarePaginator
    {
        return $this->electionRepository->getOpenForCandidacy($request);
    }

    //Délègue getGlobalStats au repository.
    // Appelée par ElectionController::stats() à la place des Election::count() / where() directs.
    public function getGlobalStats(): array
    {
        return $this->electionRepository->getGlobalStats();
    }

    //Délègue getFilteredElections au repository.
    // Appelée par ElectionController::index() à la place de Election::query() direct.
    public function getFilteredElections(Request $request): LengthAwarePaginator
    {
        return $this->electionRepository->getFilteredElections($request);
    }

    /**
     * Crée un brouillon d'élection depuis Step1 du wizard.
     * Sans vérification d'abonnement — ça se fait à la publication.
     */
    public function createDraft(Organization $organization, User $creator, ElectionDTO $dto): Election
    {
        $slug = Str::slug($dto->title);
        $originalSlug = $slug;
        $counter = 1;

        while ($this->electionRepository->findBySlug($organization->id, $slug)) {
            $slug = $originalSlug . '-' . $counter++;
        }

        // Une élection privée nécessite un voter_code unique pour y accéder.
        // Généré une seule fois, à la création — jamais régénéré après.
        $voterCode = $dto->electionMode === 'private' ? generate_voter_code() : null;

        $election = $this->electionRepository->create([
            'organization_id'        => $organization->id,
            'created_by'             => $creator->id,
            'uuid'                   => Str::uuid()->toString(),
            'title'                  => $dto->title,
            'slug'                   => $slug,
            'voter_code'             => $voterCode,
            'short_description'      => $dto->shortDescription,
            'description'            => $dto->description,
            'banner'                 => $dto->banner,
            'election_mode'          => $dto->electionMode,
            'vote_type'              => $dto->voteType,
            'visibility_type'        => $dto->visibilityType,
            'payment_type'           => $dto->paymentType,
            'verification_mode'      => $dto->verificationMode,
            'start_at'               => $dto->startAt,
            'end_at'                 => $dto->endAt,
            'max_votes_per_user'     => $dto->maxVotesPerUser,
            'vote_price'             => $dto->votePrice,
            'currency'               => $dto->currency,
            'real_time_results'      => $dto->realTimeResults,
            'public_results'         => $dto->publicResults,
            'allow_guest_vote'       => $dto->allowGuestVote,
            'otp_required'           => $dto->otpRequired,
            'fraud_detection_enabled' => $dto->fraudDetectionEnabled,
            'timezone'               => $dto->timezone,
            'has_categories'         => $dto->hasCategories,
            'accepts_candidates'     => $dto->acceptsCandidates,
            'candidacy_start_at'     => $dto->candidacyStartAt,
            'candidacy_end_at'       => $dto->candidacyEndAt,
            'max_candidates'         => $dto->maxCandidates,
            'status'                 => ElectionStatus::DRAFT->value,
            'public_weight'          => $dto->publicWeight ?? 1.0,
            'jury_weight'            => $dto->juryWeight ?? 0.0,
            'auto_advance_rounds'    => $dto->autoAdvanceRounds ?? false,
        ]);

        $this->replaceRoundConfiguration($election, $dto);

        return $election;
    }

    public function create(Organization $organization, User $creator, ElectionDTO $dto): Election
    {
        // Vérifier que l'organisation a un abonnement actif
        if (! $organization->hasActiveSubscription()) {
            throw ElectionException::noActiveSubscription();
        }

        // Vérifier que le quota d'élections du plan n'est pas atteint.
        // max_elections = -1 signifie illimité (plan Enterprise).
        // On ne compte pas les élections annulées ou archivées.
        $currentSubscription = $organization->getCurrentSubscription();
        if ($currentSubscription) {
            $plan = $currentSubscription->plan;
            if ($plan->max_elections !== -1) {
                $activeElectionsCount = $organization->elections()
                    ->whereNotIn('status', ['cancelled', 'archived'])
                    ->count();

                if ($activeElectionsCount >= $plan->max_elections) {
                    throw ElectionException::electionLimitReached($plan->max_elections);
                }
            }
        }
        // Generation du  slug unique pour l'élection
        $slug = Str::slug($dto->title);
        $originalSlug = $slug;
        $counter = 1;

        while ($this->electionRepository->findBySlug($organization->id, $slug)) {
            $slug = $originalSlug . '-' . $counter++;
        }
        // Une élection privée nécessite un voter_code unique pour y accéder.
        $voterCode = $dto->electionMode === 'private' ? generate_voter_code() : null;

        $election = $this->electionRepository->create([
            'organization_id' => $organization->id,
            'created_by' => $creator->id,
            'title' => $dto->title,
            'slug' => $slug,
            'voter_code' => $voterCode,
            'short_description' => $dto->shortDescription,
            'description' => $dto->description,
            'banner' => $dto->banner,
            'election_mode' => $dto->electionMode,
            'vote_type' => $dto->voteType,
            'visibility_type' => $dto->visibilityType,
            'payment_type' => $dto->paymentType,
            'verification_mode' => $dto->verificationMode,
            'start_at' => $dto->startAt,
            'end_at' => $dto->endAt,
            'max_votes_per_user' => $dto->maxVotesPerUser,
            'max_choices' => $dto->maxChoices,
            'ranking_enabled' => $dto->rankingEnabled,
            'otp_required' => $dto->otpRequired,
            'public_results' => $dto->publicResults,
            'real_time_results' => $dto->realTimeResults,
            'allow_guest_vote' => $dto->allowGuestVote,
            'fraud_detection_enabled' => $dto->fraudDetectionEnabled,
            'timezone'                => $dto->timezone,
            'currency' => $dto->currency,
            'vote_price' => $dto->votePrice,

            // ── Phase de candidature ──────────────────────────────
            'accepts_candidates' => $dto->acceptsCandidates,
            'candidacy_start_at' => $dto->candidacyStartAt,
            'candidacy_end_at'   => $dto->candidacyEndAt,
            'max_candidates'     => $dto->maxCandidates,
            'has_categories'     => $dto->hasCategories,
            'public_weight'      => $dto->publicWeight ?? 1.0,
            'jury_weight'        => $dto->juryWeight ?? 0.0,
            'auto_advance_rounds' => $dto->autoAdvanceRounds ?? false,
        ]);

        $this->replaceRoundConfiguration($election, $dto);

        // Create settings
        if ($dto->settings) {
            $election->settings()->create($dto->settings);
        }

        // Assign creator as manager
        $election->users()->attach($creator->id, [
            'role_slug' => 'creator',
            'joined_at' => now(),
            'status' => 'active',
        ]);

        return $election;
    }

    public function update(Election $election, ElectionDTO $dto): Election
    {
        if (! $election->is_editable) {
            throw ElectionException::invalidStatus();
        }

        // Update slug if title changed
        if ($dto->title && $dto->title !== $election->title) {
            $slug = Str::slug($dto->title);
            $originalSlug = $slug;
            $counter = 1;

            while ($this->electionRepository->findBySlug($election->organization_id, $slug) && $slug !== $election->slug) {
                $slug = $originalSlug . '-' . $counter++;
            }

            $election->slug = $slug;
        }

        $newElectionMode = $dto->electionMode ?? $election->election_mode;
        $voterCode = $election->voter_code;

        if ($newElectionMode === 'private' && empty($voterCode)) {
            $voterCode = generate_voter_code();
        }

        $election->fill([
            'title'               => $dto->title              ?? $election->title,
            'banner'              => $dto->banner             ?? $election->banner,
            'short_description'   => $dto->shortDescription   ?? $election->short_description,
            'description'         => $dto->description        ?? $election->description,
            'election_mode'       => $dto->electionMode       ?? $election->election_mode,
            'voter_code'          => $voterCode,
            'vote_type'           => $dto->voteType           ?? $election->vote_type,
            'visibility_type'     => $dto->visibilityType     ?? $election->visibility_type,
            'payment_type'        => $dto->paymentType        ?? $election->payment_type,
            'verification_mode'   => $dto->verificationMode   ?? $election->verification_mode,
            'start_at'            => $dto->startAt            ?? $election->start_at,
            'end_at'              => $dto->endAt              ?? $election->end_at,
            'max_votes_per_user'  => $dto->maxVotesPerUser    ?? $election->max_votes_per_user,
            'vote_price'          => $dto->votePrice          ?? $election->vote_price,
            'currency'            => $dto->currency           ?? $election->currency,
            'real_time_results'   => $dto->realTimeResults    ?? $election->real_time_results,
            'public_results'      => $dto->publicResults      ?? $election->public_results,
            'allow_guest_vote'    => $dto->allowGuestVote     ?? $election->allow_guest_vote,
            'otp_required'        => $dto->otpRequired        ?? $election->otp_required,
            'has_categories'      => $dto->hasCategories      ?? $election->has_categories,
            'auto_advance_rounds' => $dto->autoAdvanceRounds ?? ($election->auto_advance_rounds ?? false),

            // Phase de candidature
            'accepts_candidates'  => $dto->acceptsCandidates  ?? $election->accepts_candidates,
            'candidacy_start_at'  => $dto->candidacyStartAt   ?? $election->candidacy_start_at,
            'candidacy_end_at'    => $dto->candidacyEndAt     ?? $election->candidacy_end_at,
            'max_candidates'      => $dto->maxCandidates      ?? $election->max_candidates,
            'public_weight'       => $dto->publicWeight       ?? $election->public_weight,
            'jury_weight'         => $dto->juryWeight         ?? $election->jury_weight,
        ]);

        $election->save();

        if ($election->status->value === 'draft' && $dto->rounds !== []) {
            $this->replaceRoundConfiguration($election, $dto);
        }

        return $election;
    }

    /**
     * Alias explicite pour la mise à jour d'un draft depuis le wizard.
     * Même logique que update() — rend l'intention claire dans le controller.
     */
    public function updateDraft(Election $election, ElectionDTO $dto): Election
    {
        return $this->update($election, $dto);
    }

    private function replaceRoundConfiguration(Election $election, ElectionDTO $dto): void
    {
        $rounds = $dto->rounds;
        if ($rounds === []) {
            $rounds = [[
                'starts_at' => $dto->startAt,
                'ends_at' => $dto->endAt,
                'candidates_to_advance' => null,
            ]];
        }

        DB::transaction(function () use ($election, $rounds): void {
            $election->rounds()->delete();
            foreach (array_values($rounds) as $index => $roundData) {
                $election->rounds()->create([
                    'uuid' => Str::uuid()->toString(),
                    'round_number' => $index + 1,
                    'candidates_to_advance' => $roundData['candidates_to_advance'] ?? null,
                    'starts_at' => $roundData['starts_at'],
                    'ends_at' => $roundData['ends_at'],
                    'status' => 'scheduled',
                ]);
            }

            $election->update([
                'start_at' => $rounds[0]['starts_at'],
                'end_at' => $rounds[array_key_last($rounds)]['ends_at'],
            ]);
        });
    }

    private function syncInitialRoundCandidates(Election $election, ?ElectionRound $round = null): void
    {
        $round ??= $election->rounds()->where('round_number', 1)->first();
        if (! $round) {
            return;
        }

        $candidateIds = $election->candidates()->approved()->pluck('candidates.id')->all();
        $round->candidates()->sync(collect($candidateIds)->mapWithKeys(fn ($id) => [$id => ['status' => 'eligible']])->all());
    }

    public function publish(Election $election): void
    {
        if (! in_array($election->status->value, ['draft', 'pending'])) {
            throw ElectionException::invalidStatus();
        }
        // ── Vérification abonnement (commune aux deux chemins) ────────
        $organization = $election->organization;

        // Abonnement exigé par défaut, y compris si APP_ENV est mal configuré
        // sur le serveur. Le contournement (dev local uniquement) passe par un
        // flag env explicite — voir config/votecount.php.
        if (! config('votecount.allow_publish_without_subscription')
            && ! $organization->hasActiveSubscription()) {
            throw new \Exception(
                'Un abonnement actif est requis pour publier une élection.'
            );
        }

        $subscription = $organization->getCurrentSubscription();
        $plan = $subscription->plan;

        if ($plan->max_elections !== -1) {
            $activeCount = $organization->elections()
                ->whereIn('status', ['published', 'ongoing'])
                ->count();

            if ($activeCount >= $plan->max_elections) {
                throw new \Exception(
                    "Votre abonnement ({$plan->name}) est limité à {$plan->max_elections} élection(s) active(s). "
                        . 'Passez à un abonnement supérieur pour en publier davantage.'
                );
            }
        }
        if ($election->accepts_candidates) {
            $this->syncInitialRoundCandidates($election);
            $election->publish();
            event(new ElectionPublished($election));
            return;
        }
        // Bloquer seulement si aucun candidat approuvé n'existe
        // Les candidats ajoutés par l'admin sont approuvés automatiquement
        // Les candidatures publiques passent par pending → approved manuellement
        $approvedCount = $election->candidates()->where('status', 'approved')->count();

        if ($approvedCount < 2) {
            throw new \Exception(
                'Impossible de publier une élection avec moins de 2 candidats approuvés. '
                    . 'Ajoutez des candidats, ou activez les candidatures publiques depuis les paramètres de l\'élection.'
            );
        }
        $this->syncInitialRoundCandidates($election);
        $election->publish();

        event(new ElectionPublished($election));
    }

    public function start(Election $election): void
    {
        if ($election->status->value !== 'published') {
            throw ElectionException::invalidStatus();
        }

        if ($election->start_at > now()) {
            throw new \Exception('Election start date is in the future');
        }

        $election->start();

        $firstRound = $election->rounds()->where('round_number', 1)->first();
        if ($firstRound) {
            $firstRound->update(['status' => 'active']);
            $this->syncInitialRoundCandidates($election, $firstRound);
        }

        event(new ElectionStarted($election));
    }

    public function startRound(ElectionRound $round): void
    {
        if ($round->status !== 'scheduled') {
            throw new \DomainException('Ce tour n’est pas en attente de démarrage.');
        }
        if ($round->starts_at > now() || $round->ends_at <= now()) {
            throw new \DomainException('La période configurée de ce tour n’est pas ouverte.');
        }
        if ($round->round_number > 1 && $round->previousRound()?->status !== 'completed') {
            throw new \DomainException('Le tour précédent doit être calculé et ses qualifications résolues.');
        }
        if ($round->candidates()->wherePivot('status', 'eligible')->count() < 2) {
            throw new \DomainException('Au moins deux candidats qualifiés sont requis pour démarrer ce tour.');
        }

        $round->update(['status' => 'active']);
        if ($round->election->status->value !== 'ongoing') {
            $round->election->start();
        }
    }

    public function closeRound(ElectionRound $round): void
    {
        if ($round->status !== 'active') {
            throw new \DomainException('Seul un tour actif peut être clôturé.');
        }

        $round->update(['status' => 'closed']);
        dispatch(new CalculateElectionResults($round->election, $round));
    }

    public function end(Election $election): void
    {
        if (! in_array($election->status->value, ['published', 'ongoing', 'paused'])) {
            throw ElectionException::invalidStatus();
        }

        $activeRound = $election->activeRound;
        if ($activeRound) {
            $this->closeRound($activeRound);
        } else {
            $election->close();
            dispatch(new CalculateElectionResults($election));
        }

        event(new ElectionEnded($election));
    }

    /**
     * Suspend une élection en cours : les votes sont bloqués (is_votable
     * exige le statut ONGOING) sans clôturer le scrutin ni recalculer les
     * résultats. Réversible via resume() tant que la date de fin n'est pas
     * dépassée.
     */
    public function pause(Election $election): void
    {
        if ($election->status->value !== 'ongoing') {
            throw ElectionException::invalidStatus();
        }

        $election->pause();
    }

    /**
     * Relance une élection suspendue. Refusé si la date de fin est déjà
     * passée : reprendre n'aurait aucun sens, le créneau de vote est clos.
     */
    public function resume(Election $election): void
    {
        if ($election->status->value !== 'paused') {
            throw ElectionException::invalidStatus();
        }

        if ($election->end_at <= now()) {
            throw new \Exception('La période de vote est terminée, impossible de reprendre cette élection.');
        }

        $election->resume();
    }

    public function addManager(Election $election, User $user, string $role = 'manager'): void
    {
        if ($election->users()->where('user_id', $user->id)->exists()) {
            throw new \Exception('User is already a manager');
        }

        $election->users()->attach($user->id, [
            'role_slug' => $role,
            'assigned_by' => Auth::user()->id,
            'joined_at' => now(),
            'status' => 'active',
        ]);
    }

    public function removeManager(Election $election, User $user): void
    {
        if ($election->created_by === $user->id) {
            throw new \Exception('Cannot remove the election creator');
        }

        $election->users()->detach($user->id);
    }

    public function getStatistics(Election $election): array
    {
        return [
            'total_votes' => $election->total_votes,
            'total_electors' => $election->electors()->count(),
            'participation_rate' => $election->getParticipationRate(),
            'total_revenue' => $election->total_revenue,
            'remaining_time' => $election->remaining_time,
            'progress_percentage' => $election->progress_percentage,
        ];
    }
}
