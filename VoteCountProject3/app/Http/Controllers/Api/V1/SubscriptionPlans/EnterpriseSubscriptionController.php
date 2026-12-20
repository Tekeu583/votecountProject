<?php

namespace App\Http\Controllers\Api\V1\SubscriptionPlans;

use App\Http\Controllers\Api\V1\BaseApiController;
use App\Http\Resources\Api\V1\SubscriptionPlanResource;
use App\Models\EnterpriseSubscriptionOption;
use App\Models\Organization;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class EnterpriseSubscriptionController extends BaseApiController
{
    public function configuration(): JsonResponse
    {
        $basePlan = SubscriptionPlan::query()
            ->where('slug', 'enterprise')
            ->whereNull('organization_id')
            ->where('status', 'active')
            ->firstOrFail();

        $options = EnterpriseSubscriptionOption::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (EnterpriseSubscriptionOption $option) => $this->optionPayload($option));

        return $this->success([
            'base_plan' => [
                'name' => $basePlan->name,
                'price' => (float) $basePlan->price,
                'currency' => $basePlan->currency,
                'duration_days' => $basePlan->duration_days,
                'max_elections' => $basePlan->max_elections,
                'max_votes' => $basePlan->max_votes,
                'max_candidates' => $basePlan->max_candidates,
                'max_storage_gb' => $basePlan->max_storage_gb,
                'features' => $basePlan->features ?? [],
            ],
            'options' => $options,
        ]);
    }

    public function manageOptions(): JsonResponse
    {
        if (! Auth::user()->can('manage subscription plans')) {
            return $this->forbidden('Vous n’avez pas les droits pour gérer ces options.');
        }

        $options = EnterpriseSubscriptionOption::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (EnterpriseSubscriptionOption $option) => $this->optionPayload($option));

        return $this->success($options);
    }

    public function storeOption(Request $request): JsonResponse
    {
        if (! Auth::user()->can('manage subscription plans')) {
            return $this->forbidden('Vous n’avez pas les droits pour gérer ces options.');
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'pricing_type' => ['required', Rule::in(['fixed', 'per_unit'])],
            'price' => ['required', 'numeric', 'min:0', 'max:1000000000'],
            'unit_label' => ['nullable', 'string', 'max:60'],
            'max_quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'quota_key' => ['nullable', Rule::in(['max_storage_gb'])],
            'quota_increment' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
        ]);

        $option = $this->createOptionFromData($data);

        return $this->created($this->optionPayload($option), 'Option créée');
    }

    public function updateOption(Request $request, EnterpriseSubscriptionOption $option): JsonResponse
    {
        if (! Auth::user()->can('manage subscription plans')) {
            return $this->forbidden('Vous n’avez pas les droits pour gérer ces options.');
        }

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'pricing_type' => ['sometimes', Rule::in(['fixed', 'per_unit'])],
            'price' => ['sometimes', 'numeric', 'min:0', 'max:1000000000'],
            'unit_label' => ['nullable', 'string', 'max:60'],
            'max_quantity' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'quota_key' => ['nullable', Rule::in(['max_storage_gb'])],
            'quota_increment' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
        ]);

        if (($data['pricing_type'] ?? $option->pricing_type) === 'fixed') {
            $data['max_quantity'] = 1;
        } elseif (! array_key_exists('unit_label', $data) && ! $option->unit_label) {
            abort(422, 'Précisez l’unité facturée pour une option au tarif unitaire.');
        } elseif (($data['pricing_type'] ?? $option->pricing_type) === 'per_unit' && empty($data['unit_label'] ?? $option->unit_label)) {
            abort(422, 'Précisez l’unité facturée pour une option au tarif unitaire.');
        }
        if (array_key_exists('quota_key', $data) && ! $data['quota_key']) {
            $data['quota_increment'] = 0;
        }

        $option->update($data);

        return $this->success($this->optionPayload($option->fresh()), 'Option mise à jour');
    }

    public function destroyOption(EnterpriseSubscriptionOption $option): JsonResponse
    {
        if (! Auth::user()->can('manage subscription plans')) {
            return $this->forbidden('Vous n’avez pas les droits pour gérer ces options.');
        }

        $option->delete();

        return $this->noContent('Option supprimée');
    }

    public function quote(Request $request, string $organizationUuid): JsonResponse
    {
        $organization = $this->authorizedOrganization($organizationUuid);
        if ($organization instanceof JsonResponse) {
            return $organization;
        }

        $selection = $this->validateSelection($request);
        $quote = $this->calculateQuote($selection);
        $matchingSubscription = $this->findMatchingActiveSubscription($organization, $quote);

        return $this->success(array_merge($quote, [
            'already_subscribed' => $matchingSubscription !== null,
            'matching_subscription' => $matchingSubscription ? [
                'plan_name' => $matchingSubscription->plan->name,
                'end_at' => $matchingSubscription->end_at,
            ] : null,
        ]));
    }

    public function createPlan(Request $request, string $organizationUuid): JsonResponse
    {
        $organization = $this->authorizedOrganization($organizationUuid);
        if ($organization instanceof JsonResponse) {
            return $organization;
        }

        $selection = $this->validateSelection($request);
        $quote = $this->calculateQuote($selection);
        if ($this->findMatchingActiveSubscription($organization, $quote)) {
            abort(409, 'Votre organisation possède déjà un abonnement actif avec cette configuration. Aucun nouveau paiement ne sera créé.');
        }
        $basePlan = $quote['base_plan'];

        $configuration = $this->configurationFromQuote($quote);
        $plan = DB::transaction(function () use ($organization, $quote, $basePlan, $configuration) {
            $uuid = (string) Str::uuid();
            $suffix = substr(str_replace('-', '', $uuid), 0, 12);
            $features = $basePlan['features'];

            foreach ($quote['items'] as $item) {
                $features[] = $item['quantity'] > 1
                    ? $item['name'].' × '.$item['quantity']
                    : $item['name'];
            }

            return SubscriptionPlan::create([
                'uuid' => $uuid,
                'organization_id' => $organization->id,
                'name' => 'Entreprise personnalisé '.$suffix,
                'slug' => 'enterprise-custom-'.$organization->id.'-'.$suffix,
                'description' => 'Configuration personnalisée de l’offre Entreprise pour '.$organization->name,
                'price' => $quote['total'],
                'currency' => $basePlan['currency'],
                'duration_days' => $basePlan['duration_days'],
                'max_elections' => $basePlan['max_elections'],
                'max_votes' => $basePlan['max_votes'],
                'max_candidates' => $basePlan['max_candidates'],
                'max_storage_gb' => $quote['max_storage_gb'],
                'features' => array_values(array_unique($features)),
                'enterprise_configuration' => $configuration,
                'status' => 'active',
            ]);
        });

        $plan->load('organization');

        return $this->created([
            'plan' => new SubscriptionPlanResource($plan),
            'quote' => $quote,
        ], 'Offre personnalisée créée');
    }

    private function authorizedOrganization(string $organizationUuid): Organization|JsonResponse
    {
        $organization = Organization::where('uuid', $organizationUuid)->firstOrFail();
        $user = Auth::user();

        $isMember = $organization->users()
            ->where('users.id', $user->id)
            ->wherePivot('status', 'active')
            ->exists();

        if (! $user->hasRole('super_admin') && ! $isMember && $organization->owner_user_id !== $user->id) {
            return $this->forbidden('Accès non autorisé à cette organisation');
        }

        return $organization;
    }

    private function validateSelection(Request $request): array
    {
        $data = $request->validate([
            'options' => ['sometimes', 'array'],
            'options.*.uuid' => ['required', 'uuid', 'distinct'],
            'options.*.quantity' => ['required', 'integer', 'min:0'],
        ]);

        return $data['options'] ?? [];
    }

    private function calculateQuote(array $selection): array
    {
        $basePlan = SubscriptionPlan::query()
            ->where('slug', 'enterprise')
            ->whereNull('organization_id')
            ->where('status', 'active')
            ->firstOrFail();

        $selection = collect($selection)->keyBy('uuid');
        $options = EnterpriseSubscriptionOption::query()
            ->where('is_active', true)
            ->whereIn('uuid', $selection->keys())
            ->orderBy('sort_order')
            ->get();

        if ($options->count() !== $selection->count()) {
            abort(422, 'Une option sélectionnée n’est plus disponible. Rechargez le configurateur.');
        }

        $totalCents = (int) round(((float) $basePlan->price) * 100);
        $storageGb = (int) $basePlan->max_storage_gb;
        $items = [];

        foreach ($options as $option) {
            $quantity = (int) $selection[$option->uuid]['quantity'];
            if ($quantity === 0) {
                continue;
            }

            if ($quantity > $option->max_quantity || ($option->pricing_type === 'fixed' && $quantity > 1)) {
                abort(422, "La quantité sélectionnée pour « {$option->name} » n’est pas valide.");
            }

            $unitPriceCents = (int) round(((float) $option->price) * 100);
            $subtotalCents = $unitPriceCents * $quantity;
            $totalCents += $subtotalCents;

            if ($option->quota_key === 'max_storage_gb') {
                $storageGb += $option->quota_increment * $quantity;
                if ($storageGb > 2147483647) {
                    abort(422, 'Le stockage configuré dépasse la limite maximale prise en charge.');
                }
            }

            $items[] = [
                'uuid' => $option->uuid,
                'name' => $option->name,
                'pricing_type' => $option->pricing_type,
                'unit_label' => $option->unit_label,
                'quantity' => $quantity,
                'unit_price' => $unitPriceCents / 100,
                'subtotal' => $subtotalCents / 100,
            ];
        }

        if ($totalCents > 9999999999) {
            abort(422, 'Le montant configuré dépasse la limite de facturation prise en charge.');
        }

        return [
            'base_plan' => [
                'name' => $basePlan->name,
                'price' => (float) $basePlan->price,
                'currency' => $basePlan->currency,
                'duration_days' => $basePlan->duration_days,
                'max_elections' => $basePlan->max_elections,
                'max_votes' => $basePlan->max_votes,
                'max_candidates' => $basePlan->max_candidates,
                'max_storage_gb' => $basePlan->max_storage_gb,
                'features' => $basePlan->features ?? [],
            ],
            'base_price' => (int) round(((float) $basePlan->price) * 100) / 100,
            'items' => $items,
            'total' => $totalCents / 100,
            'currency' => $basePlan->currency,
            'duration_days' => $basePlan->duration_days,
            'max_storage_gb' => $storageGb,
        ];
    }

    private function findMatchingActiveSubscription(Organization $organization, array $quote): ?Subscription
    {
        $configuration = $this->configurationFromQuote($quote);
        $expectedFeatures = $this->featuresFromQuote($quote);

        return Subscription::query()
            ->with('plan')
            ->where('organization_id', $organization->id)
            ->where('status', 'active')
            ->where('end_at', '>', now())
            ->get()
            ->first(function (Subscription $subscription) use ($quote, $configuration, $expectedFeatures) {
                $plan = $subscription->plan;
                if (! $plan) {
                    return false;
                }

                if ($plan->enterprise_configuration !== null) {
                    return $plan->enterprise_configuration === $configuration;
                }

                // Compatibilité avec les forfaits personnalisés créés avant
                // l'enregistrement de leur configuration structurée.
                $existingFeatures = $plan->features ?? [];
                sort($existingFeatures);
                $features = $expectedFeatures;
                sort($features);

                return (int) round(((float) $plan->price) * 100) === (int) round(((float) $quote['total']) * 100)
                    && $plan->currency === $quote['currency']
                    && (int) $plan->duration_days === (int) $quote['duration_days']
                    && (int) $plan->max_storage_gb === (int) $quote['max_storage_gb']
                    && (int) $plan->max_elections === (int) $quote['base_plan']['max_elections']
                    && (int) $plan->max_votes === (int) $quote['base_plan']['max_votes']
                    && (int) $plan->max_candidates === (int) $quote['base_plan']['max_candidates']
                    && $existingFeatures === $features;
            });
    }

    private function configurationFromQuote(array $quote): array
    {
        $configuration = [];
        foreach ($quote['items'] as $item) {
            $configuration[$item['uuid']] = (int) $item['quantity'];
        }
        ksort($configuration);

        return $configuration;
    }

    private function featuresFromQuote(array $quote): array
    {
        $features = $quote['base_plan']['features'];
        foreach ($quote['items'] as $item) {
            $features[] = $item['quantity'] > 1
                ? $item['name'].' × '.$item['quantity']
                : $item['name'];
        }

        return array_values(array_unique($features));
    }

    private function optionPayload(EnterpriseSubscriptionOption $option): array
    {
        return [
            'uuid' => $option->uuid,
            'slug' => $option->slug,
            'name' => $option->name,
            'description' => $option->description,
            'pricing_type' => $option->pricing_type,
            'price' => (float) $option->price,
            'unit_label' => $option->unit_label,
            'max_quantity' => $option->max_quantity,
            'quota_key' => $option->quota_key,
            'quota_increment' => $option->quota_increment,
            'is_active' => $option->is_active,
            'sort_order' => $option->sort_order,
        ];
    }

    private function createOptionFromData(array $data): EnterpriseSubscriptionOption
    {
        $slug = Str::slug($data['name']);
        $baseSlug = $slug;
        $suffix = 1;
        while (EnterpriseSubscriptionOption::where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.$suffix++;
        }

        if ($data['pricing_type'] === 'fixed') {
            $data['max_quantity'] = 1;
        } elseif (empty($data['unit_label'])) {
            abort(422, 'Précisez l’unité facturée pour une option au tarif unitaire.');
        }

        if (empty($data['quota_key'])) {
            $data['quota_increment'] = 0;
        }

        return EnterpriseSubscriptionOption::create(array_merge($data, [
            'slug' => $slug,
            'uuid' => (string) Str::uuid(),
        ]));
    }
}
