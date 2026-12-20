<?php

namespace App\Http\Controllers\Api\V1\CandidateApplications;

use App\Events\CandidateApplicationSubmitted;
use App\Http\Controllers\Api\V1\BaseApiController;
use App\Http\Requests\Api\V1\CandidateApplications\SubmitCandidateApplicationRequest;
use App\Http\Resources\Api\V1\CandidateApplicationResource;
use App\Jobs\SendCandidateApplicationStatusCode;
use App\Models\CandidateApplication;
use App\Models\Category;
use App\Models\Election;
use App\Notifications\CandidateApplicationCategoryChangeRequestedNotification;
use App\Notifications\CandidateApplicationCategoryProposalNotification;
use App\Notifications\CandidateApplicationReceivedNotification;
use App\Services\CandidateApplicationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CandidateApplicationController extends BaseApiController
{
    protected CandidateApplicationService $applicationService;

    public function __construct(CandidateApplicationService $applicationService)
    {
        $this->applicationService = $applicationService;
    }

    /**
     * Soumettre une candidature (public - sans authentification)
     */
    public function store(SubmitCandidateApplicationRequest $request, Election $election): JsonResponse
    {
        // ── Validation 1 : election_mode = public uniquement ──────────
        if ($election->election_mode !== 'public') {
            return $this->error(
                'Cette élection n\'accepte pas de candidatures publiques. '
                    .'Contactez l\'organisateur pour soumettre votre candidature.',
                null,
                403
            );
        }

        // ── Validation 2 : status = published (pas ongoing, pas draft) ─
        if ($election->status->value !== 'published') {
            $message = match ($election->status->value) {
                'ongoing' => 'Le vote est déjà en cours. Les candidatures sont closes.',
                'draft' => 'Cette élection n\'est pas encore publiée.',
                'closed' => 'Cette élection est terminée.',
                'cancelled' => 'Cette élection a été annulée.',
                default => 'Les candidatures ne sont pas ouvertes pour cette élection.',
            };

            return $this->error($message, null, 422);
        }

        // ── Validation 3 : accepts_candidates activé ──────────────────
        if (! $election->accepts_candidates) {
            return $this->error(
                'Les candidatures ne sont pas activées pour cette élection.',
                null,
                422
            );
        }

        // ── Validation 4 : fenêtre temporelle ─────────────────────────
        $now = now();

        if ($election->candidacy_start_at && $election->candidacy_start_at > $now) {
            return $this->error(
                'Les candidatures ne sont pas encore ouvertes. '
                    .'Ouverture le '.$election->candidacy_start_at->translatedFormat('d F Y à H:i'),
                null,
                422
            );
        }

        if ($election->candidacy_end_at && $election->candidacy_end_at < $now) {
            return $this->error(
                'La période de candidature est expirée depuis le '
                    .$election->candidacy_end_at->translatedFormat('d F Y à H:i').'.',
                null,
                422
            );
        }

        // ── Validation 5 : places disponibles ─────────────────────────
        if ($election->max_candidates > 0) {
            $currentCount = $election->candidates()->count();

            if ($currentCount >= $election->max_candidates) {
                return $this->error(
                    'Le nombre maximum de candidats a été atteint pour cette élection.',
                    null,
                    422
                );
            }
        }

        // Vérifier si le candidat a déjà postulé avec cet email
        $existingApplication = CandidateApplication::where('election_id', $election->id)
            ->where('email', $request->email)
            ->first();

        if ($existingApplication) {
            return $this->error('Vous avez déjà soumis une candidature pour cette élection', null, 400);
        }

        $data = $request->validated();
        $data['category_id'] = $request->resolveCategoryId();
        $application = $this->applicationService->submit($election, $data);

        event(new CandidateApplicationSubmitted($application));
        Notification::route('mail', $application->email)
            ->notify(new CandidateApplicationReceivedNotification($application->full_name, $election->title));

        return $this->created(new CandidateApplicationResource($application), 'Candidature soumise avec succès. Elle est en attente de validation par l\'organisateur.');
    }

    /**
     * Liste des candidatures (admin)
     */
    public function index(Request $request, Election $election): JsonResponse
    {
        $this->authorize('viewAny', CandidateApplication::class);

        $query = $election->candidateApplications()->with(['category', 'proposedCategory']);

        if ($request->has('status')) {
            $query->where('application_status', $request->status);
        }

        $applications = $query->orderBy('created_at', 'desc')
            ->paginate($request->get('per_page', 15));

        return $this->paginated($applications, CandidateApplicationResource::class);
    }

    /**
     * Détail d'une candidature (admin)
     */
    public function show(Election $election, CandidateApplication $candidateApplication): JsonResponse
    {
        $this->authorize('view', $candidateApplication);

        return $this->success(new CandidateApplicationResource($candidateApplication));
    }

    /** Preview an application file for an authorized election organizer. */
    public function document(Election $election, CandidateApplication $candidateApplication, string $type): BinaryFileResponse|JsonResponse
    {
        $this->authorize('view', $candidateApplication);

        if ($candidateApplication->election_id !== $election->id) {
            return $this->notFound('Candidature non trouvée.');
        }

        $path = match ($type) {
            'photo' => $candidateApplication->photo,
            'identity' => $candidateApplication->identity_document,
            default => null,
        };

        if (! $path || ! Storage::disk('public')->exists($path)) {
            return $this->notFound('Document non disponible.');
        }

        return response()->file(Storage::disk('public')->path($path), [
            'Content-Disposition' => 'inline; filename="'.basename($path).'"',
        ]);
    }

    /**
     * Approuver une candidature (admin)
     */
    public function approve(Request $request, Election $election, CandidateApplication $candidateApplication): JsonResponse
    {
        $this->authorize('approve', $candidateApplication);

        if ($candidateApplication->election_id !== $election->id) {
            return $this->error('Cette candidature ne concerne pas cette élection.', null, 404);
        }

        $this->applicationService->approve($candidateApplication, Auth::user()->id);

        return $this->success(null, 'Candidature approuvée avec succès');
    }

    public function proposeCategory(Request $request, Election $election, CandidateApplication $candidateApplication): JsonResponse
    {
        $this->authorize('approve', $candidateApplication);
        if ($candidateApplication->election_id !== $election->id
            || $candidateApplication->application_status !== 'pending'
            || ! $election->has_categories) {
            return $this->error('Cette candidature ne peut pas recevoir de catégorie.', null, 422);
        }

        $validated = $request->validate(['category_uuid' => 'required|uuid']);
        $category = Category::query()
            ->where('uuid', $validated['category_uuid'])
            ->where('election_id', $election->id)
            ->where('status', 'active')
            ->first();

        if (! $category) {
            return $this->error('Choisissez une catégorie active de cette élection.', null, 422);
        }

        $token = Str::random(64);
        $candidateApplication->forceFill([
            'proposed_category_id' => $category->id,
            'category_confirmation_status' => 'awaiting_candidate',
            'category_confirmation_token_hash' => Hash::make($token),
            'category_confirmation_expires_at' => now()->addDays(7),
        ])->save();

        Notification::route('mail', $candidateApplication->email)->notify(
            new CandidateApplicationCategoryProposalNotification(
                $candidateApplication->full_name,
                $election->uuid,
                $election->title,
                $candidateApplication->uuid,
                $category->name,
                $token,
            )
        );

        return $this->success(null, 'La proposition de catégorie a été envoyée au candidat.');
    }

    public function showCategoryProposal(Request $request, Election $election, CandidateApplication $candidateApplication): JsonResponse
    {
        $token = $request->query('token', '');
        if (! $this->hasValidCategoryProposal($candidateApplication, $election, $token)) {
            return $this->error('Ce lien de confirmation est invalide ou expiré.', null, 422);
        }

        $categories = $election->categories()
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['uuid', 'name']);

        return $this->success([
            'candidate_name' => $candidateApplication->full_name,
            'election_title' => $election->title,
            'proposed_category' => [
                'uuid' => $candidateApplication->proposedCategory->uuid,
                'name' => $candidateApplication->proposedCategory->name,
            ],
            'categories' => $categories,
        ]);
    }

    public function respondToCategoryProposal(Request $request, Election $election, CandidateApplication $candidateApplication): JsonResponse
    {
        $validated = $request->validate([
            'token' => 'required|string',
            'decision' => 'required|in:accept,change',
            'category_uuid' => 'required_if:decision,change|nullable|uuid',
        ]);

        if (! $this->hasValidCategoryProposal($candidateApplication, $election, $validated['token'])) {
            return $this->error('Ce lien de confirmation est invalide ou expiré.', null, 422);
        }

        if ($validated['decision'] === 'accept') {
            $candidateApplication->forceFill([
                'category_id' => $candidateApplication->proposed_category_id,
                'proposed_category_id' => null,
                'category_confirmation_status' => 'confirmed',
            ])->save();

            $message = 'Catégorie confirmée. L’organisateur pourra maintenant finaliser l’examen de votre candidature.';
        } else {
            $category = Category::query()
                ->where('uuid', $validated['category_uuid'])
                ->where('election_id', $election->id)
                ->where('status', 'active')
                ->first();

            if (! $category || $category->id === $candidateApplication->proposed_category_id) {
                return $this->error('Choisissez une autre catégorie active de cette élection.', null, 422);
            }

            $candidateApplication->forceFill([
                'proposed_category_id' => $category->id,
                'category_confirmation_status' => 'change_requested',
                'category_confirmation_token_hash' => null,
                'category_confirmation_expires_at' => null,
            ])->save();

            $recipients = $election->users()->wherePivot('role_slug', 'manager')->get();
            $owner = $election->organization()->with('owner')->first()?->owner;
            if ($owner) {
                $recipients->push($owner);
            }

            Notification::send($recipients->unique('id'), new CandidateApplicationCategoryChangeRequestedNotification(
                $candidateApplication->full_name,
                $election->title,
                $category->name,
            ));

            $message = 'Votre demande de changement de catégorie a été envoyée à l’organisateur pour validation.';
        }

        if ($validated['decision'] === 'accept') {
            $candidateApplication->forceFill([
                'category_confirmation_token_hash' => null,
                'category_confirmation_expires_at' => null,
            ])->save();
        }

        return $this->success(null, $message);
    }

    private function hasValidCategoryProposal(CandidateApplication $application, Election $election, string $token): bool
    {
        return $application->election_id === $election->id
            && $application->application_status === 'pending'
            && $application->category_confirmation_status === 'awaiting_candidate'
            && $application->proposedCategory()->where('status', 'active')->exists()
            && $application->category_confirmation_expires_at?->isFuture()
            && $application->category_confirmation_token_hash
            && Hash::check($token, $application->category_confirmation_token_hash);
    }

    /**
     * Rejeter une candidature (admin)
     */
    public function reject(Request $request, Election $election, CandidateApplication $candidateApplication): JsonResponse
    {
        $this->authorize('reject', $candidateApplication);

        $request->validate(['reason' => 'required|string|max:500']);

        $this->applicationService->reject($candidateApplication, Auth::user()->id, $request->reason);

        return $this->success(null, 'Candidature rejetée');
    }

    /** Envoie un code sans révéler si une candidature existe pour cet email. */
    public function requestStatusCode(Request $request, Election $election): JsonResponse
    {
        $request->validate(['email' => 'required|email']);
        $email = mb_strtolower(trim($request->email));
        $application = CandidateApplication::where('election_id', $election->id)
            ->whereRaw('LOWER(email) = ?', [$email])->first();

        if ($application) {
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            Cache::put($this->statusCodeCacheKey($election, $email), [
                'hash' => Hash::make($code),
                'attempts' => 0,
            ], now()->addMinutes(5));
            SendCandidateApplicationStatusCode::dispatch($application->email, $code);
        }

        return $this->success(null, 'Si une candidature correspond à cette adresse, un code de vérification a été envoyé.');
    }

    /** Retourne le statut uniquement après preuve de contrôle de l'email. */
    public function verifyStatusCode(Request $request, Election $election): JsonResponse
    {
        $request->validate([
            'email' => 'required|email',
            'code' => 'required|string|size:6|regex:/^[0-9]{6}$/',
        ]);

        $email = mb_strtolower(trim($request->email));
        $key = $this->statusCodeCacheKey($election, $email);
        $challenge = Cache::get($key);

        if (! $challenge || $challenge['attempts'] >= 5 || ! Hash::check($request->code, $challenge['hash'])) {
            if ($challenge && $challenge['attempts'] < 5) {
                $challenge['attempts']++;
                Cache::put($key, $challenge, now()->addMinutes(5));
            }

            return $this->error('Code invalide ou expiré.', null, 422);
        }

        Cache::forget($key);
        $application = CandidateApplication::where('election_id', $election->id)
            ->whereRaw('LOWER(email) = ?', [$email])->first();

        if (! $application) {
            return $this->error('Code invalide ou expiré.', null, 422);
        }

        return $this->success([
            'status' => $application->application_status,
            'status_label' => $this->getStatusLabel($application->application_status),
            'submitted_at' => $application->created_at,
            'reviewed_at' => $application->approved_at ?? $application->rejected_at,
            'rejection_reason' => $application->rejection_reason,
        ]);
    }

    private function statusCodeCacheKey(Election $election, string $email): string
    {
        return 'candidate_application_status:'.$election->uuid.':'.hash('sha256', $email);
    }

    private function getStatusLabel(string $status): string
    {
        return match ($status) {
            'pending' => 'En attente de validation',
            'approved' => 'Approuvée',
            'rejected' => 'Rejetée',
            default => $status,
        };
    }
}
