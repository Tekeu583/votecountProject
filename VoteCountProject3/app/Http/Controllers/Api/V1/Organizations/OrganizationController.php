<?php

namespace App\Http\Controllers\Api\V1\Organizations;

use App\Enums\ElectionStatus;
use App\Http\Controllers\Api\V1\BaseApiController;
use App\Http\Requests\Api\V1\Organizations\CreateOrganizationRequest;
use App\Http\Requests\Api\V1\Organizations\UpdateOrganizationRequest;
use App\Http\Resources\Api\V1\CandidateApplicationResource;
use App\Http\Resources\Api\V1\CandidateResource;
use App\Http\Resources\Api\V1\ElectorResource;
use App\Http\Resources\Api\V1\ElectionResource;
use App\Http\Resources\Api\V1\OrganizationResource;
use App\Models\Candidate;
use App\Models\CandidateApplication;
use App\Models\Election;
use App\Models\Elector;
use App\Models\Organization;
use App\Models\User;
use App\Services\OrganizationService;
use App\Services\TrashService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class OrganizationController extends BaseApiController
{
    protected OrganizationService $organizationService;

    public function __construct(OrganizationService $organizationService)
    {
        $this->organizationService = $organizationService;
    }

    /**
     * @OA\Get(
     *     path="/api/v1/organizations",
     *     summary="List organizations",
     *     tags={"Organizations"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="List of organizations"
     *     )
     * )
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Organization::class);

        $query = Organization::query();

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        if ($request->has('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('name', 'ilike', "%{$request->search}%")
                    ->orWhere('email', 'ilike', "%{$request->search}%");
            });
        }

        // withCount + subscriptions : sans ça, OrganizationResource relance 4
        // requêtes (abonnement actif x2, nb élections, nb membres) PAR organisation
        // listée au lieu d'une passe d'eager-load unique (même correctif que
        // getCandidates() ci-dessous).
        $organizations = $query->with('owner')
            ->withCount(['elections', 'users'])
            ->with('subscriptions')
            ->orderBy('created_at', 'desc')
            ->paginate($request->get('per_page', 15));

        return $this->paginated($organizations, OrganizationResource::class);
    }


    public function getCandidates(Organization $organization, Request $request): JsonResponse
    {
        $user = Auth::user();
        $isMember = $organization->users()->where('users.id', $user->id)->exists()
            || $organization->owner_user_id === $user->id;

        if (! $isMember && ! $user->hasRole('super_admin')) {
            return $this->forbidden('Accès non autorisé à cette organisation');
        }

        // Contexte de gestion authentifié → l'email des candidats est exposé
        // (masqué par défaut dans CandidateResource pour les routes publiques).
        $request->attributes->set('expose_candidate_email', true);

        $query = Candidate::query()
            ->whereHas('election', function ($q) use ($organization) {
                $q->where('organization_id', $organization->id);
            })
            ->with([
                'category',
                'election.activeRound',
                'election.creator',
                // Toutes les élections retournées ici appartiennent à LA MÊME
                // organisation (celle du path) — sans ce eager-load, chaque ligne
                // relançait 4 requêtes identiques (abonnement actif x2, nombre
                // d'élections, nombre de membres) via OrganizationResource, pour
                // au final le même résultat répété N fois.
                'election.organization' => fn ($q) => $q->withCount(['elections', 'users'])->with('subscriptions'),
            ]);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('election_uuid')) {
            $query->whereHas('election', function ($q) use ($request) {
                $q->where('uuid', $request->election_uuid);
            });
        }

        if ($request->filled('search')) {
            $query->where('full_name', 'ilike', '%' . $request->search . '%');
        }

        $candidates = $query
            ->orderBy('created_at', 'desc')
            ->paginate($request->integer('per_page', 15));

        $candidates->getCollection()->transform(function ($candidate) {
            $candidate->electionTitle = $candidate->election?->title;
            $candidate->electionUuid  = $candidate->election?->uuid;
            return $candidate;
        });

        return $this->paginated($candidates, CandidateResource::class);
    }

    /**
     * GET /api/v1/organizations/{organization}/candidate-applications
     *
     * Candidatures publiques reçues (table candidate_applications) pour TOUTES
     * les élections de l'organisation — la file d'attente que l'admin doit
     * approuver/rejeter. Distincte de getCandidates() (table candidates, les
     * candidats déjà en lice). Filtrable par statut, élection, recherche.
     */
    public function getApplications(Organization $organization, Request $request): JsonResponse
    {
        $user = Auth::user();
        $isMember = $organization->users()->where('users.id', $user->id)->exists()
            || $organization->owner_user_id === $user->id;

        if (! $isMember && ! $user->hasRole('super_admin')) {
            return $this->forbidden('Accès non autorisé à cette organisation');
        }

        $query = CandidateApplication::query()
            ->whereHas('election', fn ($q) => $q->where('organization_id', $organization->id))
            ->with(['election:id,uuid,title,has_categories', 'category', 'proposedCategory']);

        if ($request->filled('status')) {
            $query->where('application_status', $request->status);
        }

        if ($request->filled('election_uuid')) {
            $query->whereHas('election', fn ($q) => $q->where('uuid', $request->election_uuid));
        }

        if ($request->filled('search')) {
            $term = '%' . $request->search . '%';
            $query->where(fn ($q) => $q->where('first_name', 'ilike', $term)
                ->orWhere('last_name', 'ilike', $term)
                ->orWhere('email', 'ilike', $term));
        }

        $applications = $query
            ->orderBy('created_at', 'desc')
            ->paginate($request->integer('per_page', 15));

        return $this->paginated($applications, CandidateApplicationResource::class);
    }

    /**
     * GET /api/v1/organizations/{organization}/electors
     *
     * Tous les électeurs d'une organisation en une seule requête paginée
     * côté serveur — même correctif que getCandidates() : Electeurs.jsx
     * faisait jusqu'à une requête HTTP par élection pour construire la vue
     * "toutes les élections".
     */
    public function getElectors(Organization $organization, Request $request): JsonResponse
    {
        $user = Auth::user();
        $isMember = $organization->users()->where('users.id', $user->id)->exists()
            || $organization->owner_user_id === $user->id;

        if (! $isMember && ! $user->hasRole('super_admin')) {
            return $this->forbidden('Accès non autorisé à cette organisation');
        }

        $query = Elector::query()
            ->whereHas('election', function ($q) use ($organization) {
                $q->where('organization_id', $organization->id);
            })
            ->with('election');

        if ($request->filled('election_uuid')) {
            $query->whereHas('election', function ($q) use ($request) {
                $q->where('uuid', $request->election_uuid);
            });
        }

        if ($request->has('has_voted')) {
            $query->where('has_voted', $request->boolean('has_voted'));
        }

        if ($request->filled('verification_status')) {
            $query->where('verification_status', $request->verification_status);
        }

        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('full_name', 'ilike', '%' . $request->search . '%')
                    ->orWhere('email', 'ilike', '%' . $request->search . '%')
                    ->orWhere('phone', 'ilike', '%' . $request->search . '%');
            });
        }

        $electors = $query
            ->orderBy('created_at', 'desc')
            ->paginate($request->integer('per_page', 15));

        return $this->paginated($electors, ElectorResource::class);
    }

    /**
     * recuperer les organisations de l'utilisateur connecte
     * @OA\Get(
     *     path="/api/v1/organizations/my-organizations",
     *     summary="Get my organizations",
     *     tags={"Organizations"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="List of my organizations"
     *     )
     * )
     *
     * @return JsonResponse
     * @throws \Illuminate\Auth\Access\AuthorizationException
     * @throws \Throwable
     */

    public function myOrganizations(): JsonResponse
    {
        try {
            $user = Auth::user();

            // Vérifier si l'utilisateur est connecté
            if (!$user) {
                return $this->unauthorized('Utilisateur non authentifié');
            }

            // Récupérer les organisations avec vérification
            $organizations = $user->organizations()
                ->wherePivot('status', 'active')
                ->with('owner')
                ->withCount(['elections', 'users'])
                ->with('subscriptions')
                ->get();

            // Vérifier si la collection est vide
            if ($organizations->isEmpty()) {
                return $this->success([], 'Aucune organisation trouvée');
            }

            return $this->success(OrganizationResource::collection($organizations));
        } catch (\Exception $e) {
            // Logguer l'erreur pour déboguer
            Log::error('Error in myOrganizations: ' . $e->getMessage(), [
                'user_id' => Auth::id(),
                'trace' => $e->getTraceAsString()
            ]);

            return $this->error('Erreur lors de la récupération des organisations', null, 500);
        }
    }

    /**
     * Retourne les scrutins des organisations dont l'utilisateur est membre.
     */
    public function memberElections(): JsonResponse
    {
        $organizationIds = Auth::user()->organizations()
            ->wherePivot('status', 'active')
            ->pluck('organizations.id');

        $elections = Election::query()
            ->whereIn('organization_id', $organizationIds)
            ->whereNotIn('status', [ElectionStatus::DRAFT->value, ElectionStatus::CANCELLED->value])
            ->with('organization')
            ->withCount('candidates')
            ->orderByDesc('start_at')
            ->get();

        return $this->success(ElectionResource::collection($elections));
    }

    /**
     * @OA\Post(
     *     path="/api/v1/organizations",
     *     summary="Create organization",
     *     tags={"Organizations"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Response(
     *         response=201,
     *         description="Organization created"
     *     )
     * )
     */
    public function store(CreateOrganizationRequest $request): JsonResponse
    {
        $this->authorize('create', Organization::class);
        $data = $request->validated();

        if ($request->hasFile('logo')) {
            if ($data->logo && ! str_starts_with($data->logo, 'http')) {
                Storage::disk('public')->delete($data->logo);
            }

            $file = $request->file('logo');
            $filename = Str::uuid().'.'.$file->getClientOriginalExtension();
            $validated['logo'] = $file->storeAs('logos', $filename, 'public');
        }

        if ($request->hasFile('banner')) {
            if ($data->banner && ! str_starts_with($data->banner, 'http')) {
                Storage::disk('public')->delete($data->banner);
            }

            $file = $request->file('banner');
            $filename = Str::uuid().'.'.$file->getClientOriginalExtension();
            $validated['banner'] = $file->storeAs('banners', $filename, 'public');
        }

        $organization = $this->organizationService->create($data, Auth::user());

        return $this->created(new OrganizationResource($organization), 'Organization created successfully');
    }

    /**
     * @OA\Get(
     *     path="/api/v1/organizations/{organization}",
     *     summary="Get organization details",
     *     tags={"Organizations"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Organization details"
     *     )
     * )
     */
    public function show(Organization $organization): JsonResponse
    {
        $this->authorize('view', $organization);
        $organization->load(['owner', 'subscriptionPlan']);

        return $this->success(new OrganizationResource($organization));
    }

    /**
     * @OA\Put(
     *     path="/api/v1/organizations/{organization}",
     *     summary="Update organization",
     *     tags={"Organizations"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Organization updated"
     *     )
     * )
     */
    public function update(UpdateOrganizationRequest $request, Organization $organization): JsonResponse
    {
        $this->authorize('update', $organization);

        $data = $request->validated();

        if ($request->hasFile('logo')) {
            if ($data->logo && ! str_starts_with($data->logo, 'http')) {
                Storage::disk('public')->delete($data->logo);
            }

            $file = $request->file('logo');
            $filename = Str::uuid().'.'.$file->getClientOriginalExtension();
            $validated['logo'] = $file->storeAs('logos', $filename, 'public');
        }

        if ($request->hasFile('banner')) {
            if ($data->banner && ! str_starts_with($data->banner, 'http')) {
                Storage::disk('public')->delete($data->banner);
            }

            $file = $request->file('banner');
            $filename = Str::uuid().'.'.$file->getClientOriginalExtension();
            $validated['banner'] = $file->storeAs('banners', $filename, 'public');
        }
        $updatedOrganization = $this->organizationService->update($organization, $data);

        return $this->success(new OrganizationResource($updatedOrganization), 'Organization updated successfully');
    }

    /**
     * @OA\Delete(
     *     path="/api/v1/organizations/{organization}",
     *     summary="Delete organization",
     *     tags={"Organizations"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Response(
     *         response=204,
     *         description="Organization deleted"
     *     )
     * )
     */
    public function destroy(Organization $organization): JsonResponse
    {
        $this->authorize('delete', $organization);
        TrashService::snapshot($organization, $organization->id, $organization->owner_user_id);
        $this->organizationService->delete($organization);

        return $this->noContent('Organization deleted successfully');
    }

    /**
     * @OA\Post(
     *     path="/api/v1/organizations/{organization}/users",
     *     summary="Add user to organization",
     *     tags={"Organizations"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="User added"
     *     )
     * )
     */
    public function addUser(Request $request, Organization $organization): JsonResponse
    {
        $this->authorize('update', $organization);
        $request->validate([
            'email' => ['required', 'email'],
            // 'owner' exclu : déjà assigné à la création de l'organisation.
            'role' => ['required', 'string', 'in:admin,member,viewer'],
        ]);

        $user = User::where('email', $request->input('email'))->first();
        if (! $user) {
            return $this->error('Aucun utilisateur avec cet email. Le membre doit déjà posséder un compte.', null, 404);
        }

        $this->organizationService->addUser($organization, $user, $request->role);

        return $this->success(null, 'User added to organization successfully');
    }

    /**
     * Liste les membres de l'organisation (pivot organization_user).
     */
    public function listUsers(Organization $organization): JsonResponse
    {
        $this->authorize('update', $organization);

        $users = $organization->users()
            ->get()
            ->map(fn (User $user) => [
                'uuid' => $user->uuid,
                'full_name' => $user->full_name,
                'email' => $user->email,
                'photo' => $user->avatar_url,
                'role_slug' => $user->pivot->role_slug,
                'status' => $user->pivot->status,
                'joined_at' => $user->pivot->joined_at,
            ]);

        return $this->success($users);
    }

    /**
     * Change le rôle d'un membre déjà présent dans l'organisation.
     */
    public function updateUserRole(Request $request, Organization $organization, User $user): JsonResponse
    {
        $this->authorize('manageUsers', $organization);
        $request->validate([
            'role' => ['required', 'string', 'in:admin,member,viewer'],
        ]);

        $this->organizationService->changeRole($organization, $user, $request->input('role'));

        return $this->success(null, 'Rôle mis à jour avec succès.');
    }

    /**
     * @OA\Delete(
     *     path="/api/v1/organizations/{organization}/users/{user}",
     *     summary="Remove user from organization",
     *     tags={"Organizations"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="User removed"
     *     )
     * )
     */
    public function removeUser(Organization $organization, User $user): JsonResponse
    {
        $this->authorize('update', $organization);
        $this->organizationService->removeUser($organization, $user);

        return $this->success(null, 'User removed from organization successfully');
    }

    public function stats(): JsonResponse
    {
        if (! Auth::user()->isSuperAdmin()) {
            return $this->forbidden('Accès réservé au super administrateur');
        }

        return $this->success([
            'total'                => Organization::count(),
            'active'               => Organization::where('status', 'active')->count(),
            'inactive'             => Organization::where('status', 'inactive')->count(),
            'suspended'            => Organization::where('status', 'suspended')->count(),
            'new_this_month'       => Organization::whereMonth('created_at', now()->month)
                ->whereYear('created_at', now()->year)
                ->count(),
            'with_active_election' => Organization::whereHas(
                'elections',
                fn($q) =>
                $q->where('status', 'ongoing')
            )->count(),
        ], 'Organisation statistics retrieved');
    }
}
