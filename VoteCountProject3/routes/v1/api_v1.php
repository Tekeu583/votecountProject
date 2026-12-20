<?php

use App\Http\Controllers\Api\V1\Analytics\AnalyticsController;
use App\Http\Controllers\Api\V1\Audit\AuditController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\CandidateApplications\CandidateApplicationController;
use App\Http\Controllers\Api\V1\CandidateDocuments\CandidateDocumentController;
use App\Http\Controllers\Api\V1\Candidates\CandidateController;
use App\Http\Controllers\Api\V1\Candidates\FinalistController;
use App\Http\Controllers\Api\V1\Categories\CategoryController;
use App\Http\Controllers\Api\V1\Elections\ElectionCategoryController;
use App\Http\Controllers\Api\V1\Elections\ElectionController;
use App\Http\Controllers\Api\V1\Elections\ElectionRoundController;
use App\Http\Controllers\Api\V1\Elections\ElectionStaffController;
use App\Http\Controllers\Api\V1\Elections\JuryController;
use App\Http\Controllers\Api\V1\Elections\JuryCriteriaController;
use App\Http\Controllers\Api\V1\Elections\JuryScoreController;
use App\Http\Controllers\Api\V1\Electors\ElectorController;
use App\Http\Controllers\Api\V1\Notifications\NotificationController;
use App\Http\Controllers\Api\V1\Organizations\OrganizationController;
use App\Http\Controllers\Api\V1\Organizations\OrganizationKycController;
use App\Http\Controllers\Api\V1\Payments\PaymentController;
use App\Http\Controllers\Api\V1\Payments\RevenueController;
use App\Http\Controllers\Api\V1\Payments\WithdrawalController;
use App\Http\Controllers\Api\V1\Results\LiveResultsChannelController;
use App\Http\Controllers\Api\V1\Results\ResultController;
use App\Http\Controllers\Api\V1\Security\SecurityController;
use App\Http\Controllers\Api\V1\Settings\SettingController;
use App\Http\Controllers\Api\V1\Share\CandidateShareController;
use App\Http\Controllers\Api\V1\SubscriptionPlans\EnterpriseSubscriptionController;
use App\Http\Controllers\Api\V1\SubscriptionPlans\SubscriptionPlanController;
use App\Http\Controllers\Api\V1\Trash\TrashController;
use App\Http\Controllers\Api\V1\Users\UserController;
use App\Http\Controllers\Api\V1\Votes\VoteController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1 Routes
|--------------------------------------------------------------------------
*/
// ========== ROUTES TRÈS PUBLIQUES ==========
Route::post('payments/webhook/{provider}', [PaymentController::class, 'webhook']);
// Signature d'un canal Reverb privé : session utilisateur ou session OTP.
Route::post('live-results/auth', [LiveResultsChannelController::class, 'authenticate'])
    ->middleware('throttle:30,1');
// ========== ROUTES PUBLIQUES (vote sans authentification) ==========
Route::prefix('elections/{election}')->group(function () {

    // Vote public - direct, sans authentification.
    // throttle:20,1 → anti-flood bot ; le fingerprint gère déjà les doublons,
    // limite volontairement large pour ne pas bloquer un réseau partagé (NAT).
    Route::post('/vote/public', [VoteController::class, 'submitPublic'])
        ->middleware('throttle:20,1');
    // Paiement pour vote (public comme privé - sans auth)
    Route::post('/vote/payment/initiate', [PaymentController::class, 'initiateForVote']);
    Route::post('/vote/payment/verify', [PaymentController::class, 'verifyVotePayment']);
    Route::get('/vote/payment/status/{transaction_uuid}', [PaymentController::class, 'getVotePaymentStatus']);

    // Résultats - publics
    Route::get('/results/live', [ResultController::class, 'live']);
    Route::get('/results/final', [ResultController::class, 'final']);

    // Candidats - publics
    Route::get('/candidates', [CandidateController::class, 'index']);
    Route::get('/candidates/{candidate}', [CandidateController::class, 'show']);

    // Soumettre une candidature - publiques
    Route::post('/candidate-applications', [CandidateApplicationController::class, 'store']);
    // Vérifier le statut d'une candidature après validation de l'email par OTP.
    Route::post('/candidate-applications/status/request-code', [CandidateApplicationController::class, 'requestStatusCode'])
        ->middleware('throttle:5,1');
    Route::post('/candidate-applications/status/verify-code', [CandidateApplicationController::class, 'verifyStatusCode'])
        ->middleware('throttle:10,1');
    Route::get('/candidate-applications/{candidateApplication}/category-proposal', [CandidateApplicationController::class, 'showCategoryProposal']);
    Route::post('/candidate-applications/{candidateApplication}/category-proposal', [CandidateApplicationController::class, 'respondToCategoryProposal'])
        ->middleware('throttle:10,1');

    Route::get('/categories', [ElectionCategoryController::class, 'index']);

    // Vote par catégorie - publics
    Route::get('/with-categories', [ElectionController::class, 'getElectionWithCategories']);
    Route::get('/categories/{category}', [ElectionController::class, 'getCategoryDetails']);
});

// ====== vote private ======
// Vérifier le voter_code (de l'élection) + email (de l'électeur)
Route::prefix('elections')->group(function () {
    // 1. Vérifier le voter_code - obtenir un session_token
    // throttle:6,1 → empêche l'abus du renvoi d'OTP (spam d'emails aux électeurs
    // + épuisement du quota SMTP) à partir d'un voter_code partagé.
    Route::post('/vote/access/verify', [VoteController::class, 'verifyAccess'])
        ->middleware('throttle:6,1');

    // 2: Vérifier l'OTP envoyé à l'email de l'électeur.
    Route::post('/{election}/vote/access/verify-otp', [VoteController::class, 'verifyAccessOtp']);

    // 3. Choisir le candidat - demande le code de confirmation finale,
    Route::post('{election}/vote/otp/request', [VoteController::class, 'requestOtp']);

    // 4. soumet le vote avec le code de confirmation.
    Route::post('/{election}/vote/private', [VoteController::class, 'submitPrivate']);

    // 5. Vérifier  un reçu de vote (preuve de participation).
    Route::post('/vote/verify', [VoteController::class, 'verify']);
});

// ========== ROUTES AUTH PUBLIQUES ==========
Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register'])
        ->middleware('throttle:5,10');
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:10,1');

    // Vérification email
    Route::post('/verify-email/otp', [AuthController::class, 'verifyEmailOtp']);
    Route::get('/verify-email/link', [AuthController::class, 'verifyEmailLink']);
    Route::post('/verify-email/resend', [AuthController::class, 'resendVerification']);

    // Mot de passe oublié
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])
        ->middleware('throttle:4,10');
    Route::post('/forgot-password/verify-otp', [AuthController::class, 'verifyResetOtp']);
    Route::post('/reset-password', [AuthController::class, 'resetPassword']);

    Route::post('/verify-email/{token}', [AuthController::class, 'verifyEmail']);
});

// ========== ROUTES CATÉGORIES PUBLIQUES ==========
Route::prefix('categories')->group(function () {
    // Liste des catégories actives (publique)
    Route::get('/active', [CategoryController::class, 'getActiveCategories']);

    // Détails d'une catégorie avec ses candidats
    Route::get('/{category}/candidates', [CategoryController::class, 'getCandidates']);
});

// ========== ROUTES ÉLECTIONS PUBLIQUES ==========
Route::prefix('elections')->group(function () {
    Route::get('/public', [ElectionController::class, 'publicIndex']);
    Route::get('/open-for-candidacy', [ElectionController::class, 'openForCandidacy']);
    Route::get('/{election}/public-show', [ElectionController::class, 'publicShow']);
});

// ========== APERÇU DES LIENS PARTAGÉS (robots des réseaux sociaux) ==========
// Renvoie du HTML, pas du JSON : WhatsApp/Facebook n'exécutent pas JavaScript
// et ont besoin de balises Open Graph propres au candidat partagé. Le nginx du
// frontend y aiguille les robots ; les humains reçoivent la SPA.
Route::get('share/elections/{election}/candidates/{candidate}', [CandidateShareController::class, 'show'])
    ->name('share.candidate');

// Plans actifs (public)
Route::get('subscription-plans/active', [SubscriptionPlanController::class, 'getActivePlans']);
Route::get('enterprise-subscription-options', [EnterpriseSubscriptionController::class, 'configuration']);

// ========== ROUTES PROTÉGÉES (SESSION REQUISE) ==========
Route::middleware(['auth:sanctum', 'active'])->group(function () {
    // Auth
    Route::prefix('auth')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
        Route::patch('/profile', [AuthController::class, 'updateProfile']);
        Route::patch('/password', [AuthController::class, 'updatePassword']);
        Route::post('/2fa/enable', [AuthController::class, 'enableTwoFactor']);
        Route::post('/2fa/verify', [AuthController::class, 'verifyTwoFactor']);
        Route::post('/2fa/disable', [AuthController::class, 'disableTwoFactor']);
    });

    // Subscription Plans (CRUD)
    Route::get('organizations/{organizationUuid}/subscription-plans', [SubscriptionPlanController::class, 'getAvailablePlansForOrganization']);
    Route::post('organizations/{organizationUuid}/enterprise-subscription/quote', [EnterpriseSubscriptionController::class, 'quote']);
    Route::post('organizations/{organizationUuid}/enterprise-subscription/plan', [EnterpriseSubscriptionController::class, 'createPlan']);
    Route::get('enterprise-subscription-options/manage', [EnterpriseSubscriptionController::class, 'manageOptions']);
    Route::post('enterprise-subscription-options', [EnterpriseSubscriptionController::class, 'storeOption']);
    Route::put('enterprise-subscription-options/{option}', [EnterpriseSubscriptionController::class, 'updateOption']);
    Route::patch('enterprise-subscription-options/{option}', [EnterpriseSubscriptionController::class, 'updateOption']);
    Route::delete('enterprise-subscription-options/{option}', [EnterpriseSubscriptionController::class, 'destroyOption']);
    Route::get('subscription-plans', [SubscriptionPlanController::class, 'index']);
    Route::get('subscription-plans/{subscriptionPlan}', [SubscriptionPlanController::class, 'show']);
    Route::apiResource('subscription-plans', SubscriptionPlanController::class)->except(['index', 'show']);
    Route::post('subscription-plans/{subscriptionPlan}/toggle-status', [SubscriptionPlanController::class, 'toggleStatus']);

    // Users Management (CRUD + Stats + Export) — réservé au super_admin :
    // gestion des comptes de toute la plateforme (pages DashboardSuperAdmin).
    Route::prefix('users')->middleware('role:super_admin')->group(function () {
        Route::get('/stats', [UserController::class, 'stats']);
        Route::get('/export', [UserController::class, 'export']);
        Route::get('/', [UserController::class, 'index']);
        Route::post('/', [UserController::class, 'store']);
        Route::get('/{user}', [UserController::class, 'show']);
        Route::put('/{user}', [UserController::class, 'update']);
        Route::delete('/{user}', [UserController::class, 'destroy']);
        Route::post('/{user}/suspend', [UserController::class, 'suspend']);
        Route::post('/{user}/activate', [UserController::class, 'activate']);
    });

    // Organizations (CRUD)
    Route::get('organizations/my-organizations', [OrganizationController::class, 'myOrganizations']);
    Route::get('organizations/member/elections', [OrganizationController::class, 'memberElections']);
    Route::get('organizations/stats', [OrganizationController::class, 'stats']);
    Route::get('organizations/{organization}/users', [OrganizationController::class, 'listUsers']);
    Route::post('organizations/{organization}/users', [OrganizationController::class, 'addUser']);
    Route::patch('organizations/{organization}/users/{user}', [OrganizationController::class, 'updateUserRole']);
    Route::delete('organizations/{organization}/users/{user}', [OrganizationController::class, 'removeUser']);
    Route::get('organizations/{organization}/candidates', [OrganizationController::class, 'getCandidates']);
    Route::get('organizations/{organization}/candidate-applications', [OrganizationController::class, 'getApplications']);
    Route::get('organizations/{organization}/electors', [OrganizationController::class, 'getElectors']);
    Route::apiResource('organizations', OrganizationController::class);

    // Paiement de subscription (AUTH REQUISE)
    Route::prefix('subscriptions')->group(function () {
        Route::get('/', [PaymentController::class, 'adminIndex']);
        Route::get('stats', [PaymentController::class, 'adminStats']);
        Route::post('initiate', [PaymentController::class, 'initiateSubscription']);
        Route::post('verify', [PaymentController::class, 'verifySubscription']);
        Route::get('status', [PaymentController::class, 'getSubscriptionStatus']);
        Route::patch('{subscription}/auto-renew', [PaymentController::class, 'toggleAutoRenew']);
        Route::delete('{subscription}/cancel', [PaymentController::class, 'cancelSubscription']);
    });

    // Elections Management
    Route::get('elections/stats', [ElectionController::class, 'stats']);
    // route pour les elections drafts
    Route::post('elections/draft', [ElectionController::class, 'storeDraft']);
    Route::patch('elections/{election}/draft', [ElectionController::class, 'updateDraft']);

    Route::post('elections/{election}/publish', [ElectionController::class, 'publish']);
    Route::apiResource('elections', ElectionController::class);

    Route::prefix('elections/{election}')->group(function () {
        Route::post('/start', [ElectionController::class, 'start']);
        Route::post('/end', [ElectionController::class, 'end']);
        Route::post('/pause', [ElectionController::class, 'pause']);
        Route::post('/resume', [ElectionController::class, 'resume']);
        Route::get('/statistics', [ElectionController::class, 'statistics']);
        Route::post('/managers', [ElectionController::class, 'addManager']);
        Route::delete('/managers/{user}', [ElectionController::class, 'removeManager']);
        Route::get('/rounds', [ElectionRoundController::class, 'index']);
        Route::patch('/candidacy-window', [ElectionController::class, 'updateCandidacyWindow']);
        Route::patch('/rounds/{round}', [ElectionRoundController::class, 'update']);
        Route::post('/rounds/{round}/start', [ElectionRoundController::class, 'start']);
        Route::post('/rounds/{round}/resolve-tie', [ElectionRoundController::class, 'resolveTie']);
    });

    // Jury (vote_type = weighted)
    Route::get('jury/elections', [JuryController::class, 'myElections']);
    Route::prefix('elections/{election}')->group(function () {
        Route::get('/jury', [JuryController::class, 'index']);
        Route::post('/jury', [JuryController::class, 'store']);
        Route::delete('/jury/{user}', [JuryController::class, 'destroy']);

        Route::get('/jury-criteria', [JuryCriteriaController::class, 'index']);
        Route::post('/jury-criteria', [JuryCriteriaController::class, 'store']);
        Route::put('/jury-criteria/{criteria}', [JuryCriteriaController::class, 'update']);
        Route::delete('/jury-criteria/{criteria}', [JuryCriteriaController::class, 'destroy']);

        Route::get('/jury/candidates', [JuryScoreController::class, 'candidates']);
        Route::get('/jury/candidates/{candidate}/scores', [JuryScoreController::class, 'candidateScores']);
        Route::post('/jury/scores', [JuryScoreController::class, 'store']);
    });

    // Staff d'élection : gestionnaires (manager) et observateurs (observer)
    Route::get('manager/elections', [ElectionStaffController::class, 'myElections']);
    Route::prefix('elections/{election}')->group(function () {
        Route::get('/staff', [ElectionStaffController::class, 'index']);
        Route::post('/staff', [ElectionStaffController::class, 'store']);
        Route::delete('/staff/{user}', [ElectionStaffController::class, 'destroy']);
    });

    Route::get('candidates/mine', [CandidateController::class, 'mine']);

    // Gestion des documents des candidats
    Route::prefix('candidates/{candidate}')->group(function () {
        Route::get('/documents', [CandidateDocumentController::class, 'index']);
        Route::post('/documents/upload', [CandidateDocumentController::class, 'upload']);
        Route::get('/documents/{document}', [CandidateDocumentController::class, 'show']);
        Route::get('/documents/{document}/download', [CandidateDocumentController::class, 'download']);
        Route::post('/approve', [CandidateController::class, 'approve']);
        Route::post('/reject', [CandidateController::class, 'reject']);
    });

    // Obtenir les types de documents disponibles
    Route::get('/document-types', [CandidateDocumentController::class, 'getDocumentTypes']);

    // Electors Management
    Route::get('electors/mine', [ElectorController::class, 'mine']);
    Route::post('elections/{election}/electors/import', [ElectorController::class, 'import']);
    Route::post('elections/{election}/electors/send-codes', [ElectorController::class, 'sendVoterCodes']);

    Route::post('elections/{election}/electors/verify-bulk', [ElectorController::class, 'verifyBulk']);
    Route::get('elections/{election}/electors/import/{importJob}/status', [ElectorController::class, 'importStatus']);
    Route::apiResource('elections.electors', ElectorController::class)->scoped();

    Route::post('electors/{elector}/block', [ElectorController::class, 'block']);
    Route::post('electors/{elector}/verify', [ElectorController::class, 'verify']);

    // Votes (admin - consultation)
    Route::prefix('elections/{election}')->group(function () {
        Route::get('/votes', [VoteController::class, 'index']);
        Route::get('/votes/{vote}', [VoteController::class, 'show']);
        Route::get('/candidate-applications', [CandidateApplicationController::class, 'index']);
        Route::get('/candidate-applications/{candidateApplication}', [CandidateApplicationController::class, 'show']);
        Route::get('/candidate-applications/{candidateApplication}/documents/{type}', [CandidateApplicationController::class, 'document']);

        Route::post('/candidate-applications/{candidateApplication}/approve', [CandidateApplicationController::class, 'approve']);
        Route::post('/candidate-applications/{candidateApplication}/propose-category', [CandidateApplicationController::class, 'proposeCategory']);

        Route::post('/candidate-applications/{candidateApplication}/reject', [CandidateApplicationController::class, 'reject']);
        // Importer des candidatures depuis un fichier Excel/CSV
        Route::post('/candidates/import', [CandidateController::class, 'import']);
        Route::get('/candidates/import/{importJobId}/status', [CandidateController::class, 'importStatus']);

        // CRUD classique
        Route::apiResource('candidates', CandidateController::class)->scoped()->except(['index', 'show']);

        // Liste des finalistes
        Route::get('/finalists', [FinalistController::class, 'index']);

        // Promouvoir un candidat en finaliste
        Route::post('/candidates/{candidate}/promote', [FinalistController::class, 'promote']);

        // Rétrograder un finaliste
        Route::post('/candidates/{candidate}/demote', [FinalistController::class, 'demote']);

        // Élire le gagnant
        Route::post('/elect-winner', [FinalistController::class, 'electWinner']);

        // Obtenir le gagnant
        Route::get('/winner', [FinalistController::class, 'getWinner']);
    });

    // Catégories d'une élection (has_categories = true)

    Route::post('elections/{election}/create-categories', [ElectionCategoryController::class, 'store']);
    Route::put('elections/{election}/categories/{category}', [ElectionCategoryController::class, 'update']);
    Route::delete('elections/{election}/categories/{category}', [ElectionCategoryController::class, 'destroy']);
    // Vue d'ensemble des catégories d'une organisation (toutes élections confondues)
    Route::get('categories', [CategoryController::class, 'index']);

    // Télécharger le template d'import
    Route::get('/candidates/import-template', [CandidateController::class, 'downloadTemplate']);
    // Results Management
    Route::post('elections/{election}/results/calculate', [ResultController::class, 'calculate']);
    Route::get('elections/{election}/results/export', [ResultController::class, 'export']);

    // Analytics
    Route::get('analytics/dashboard', [AnalyticsController::class, 'dashboard']);
    Route::get('analytics/elections/{election}', [AnalyticsController::class, 'electionStats']);

    // Settings
    Route::get('settings', [SettingController::class, 'index']);
    Route::put('settings', [SettingController::class, 'update']);

    // Audit
    Route::get('audit-logs', [AuditController::class, 'index']);
    Route::get('audit-logs/{auditLog}', [AuditController::class, 'show']);

    // Notifications in-app
    Route::get('notifications', [NotificationController::class, 'index']);
    Route::post('notifications', [NotificationController::class, 'store']);
    Route::post('notifications/{notification}/mark-as-read', [NotificationController::class, 'markAsRead']);
    Route::delete('notifications/{notification}', [NotificationController::class, 'destroy']);

    // Sécurité (alertes de fraude au vote)
    Route::get('security/alerts', [SecurityController::class, 'index']);
    Route::get('security/alerts/stats', [SecurityController::class, 'stats']);
    Route::post('security/alerts/{securityAlert}/resolve', [SecurityController::class, 'resolve']);

    // Revenus (historique des transactions)
    Route::get('payments/transactions', [RevenueController::class, 'index']);
    Route::get('payments/transactions/stats', [RevenueController::class, 'stats']);

    // KYC des organisations (préalable aux retraits)
    Route::get('organizations/kyc/pending', [OrganizationKycController::class, 'pendingReview']);
    Route::post('organizations/{organization}/kyc', [OrganizationKycController::class, 'submit']);
    Route::get('organizations/{organization}/kyc', [OrganizationKycController::class, 'show']);
    Route::post('organizations/{organization}/kyc/review', [OrganizationKycController::class, 'review']);

    // Retraits de revenus (paiement manuel effectué par le super_admin)
    Route::get('withdrawals/balance', [WithdrawalController::class, 'balance']);
    Route::get('withdrawals', [WithdrawalController::class, 'index']);
    Route::post('withdrawals', [WithdrawalController::class, 'store'])->middleware('throttle:withdrawal-requests');
    Route::get('withdrawals/{withdrawal}', [WithdrawalController::class, 'show']);
    Route::post('withdrawals/{withdrawal}/approve', [WithdrawalController::class, 'approve']);
    Route::post('withdrawals/{withdrawal}/reject', [WithdrawalController::class, 'reject']);
    Route::post('withdrawals/{withdrawal}/mark-paid', [WithdrawalController::class, 'markPaid']);
    Route::post('withdrawals/{withdrawal}/cancel', [WithdrawalController::class, 'cancel']);

    // Corbeille
    Route::get('trash', [TrashController::class, 'index']);
    Route::post('trash/{trashRecord}/restore', [TrashController::class, 'restore']);
    Route::delete('trash/{trashRecord}', [TrashController::class, 'forceDelete']);
});
