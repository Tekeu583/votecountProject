<?php

namespace Database\Seeders;

use App\Models\EnterpriseSubscriptionOption;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class EnterpriseSubscriptionOptionsSeeder extends Seeder
{
    public function run(): void
    {
        $options = [
            [
                'slug' => 'stockage-supplementaire',
                'name' => 'Stockage supplémentaire',
                'description' => 'Ajoute une tranche de 10 Go au stockage inclus dans Enterprise.',
                'pricing_type' => 'per_unit',
                'price' => 2500,
                'unit_label' => 'par tranche de 10 Go / 30 jours',
                'max_quantity' => 990,
                'quota_key' => 'max_storage_gb',
                'quota_increment' => 10,
                'sort_order' => 1,
            ],
            [
                'slug' => 'hebergement-dedie',
                'name' => 'Hébergement dédié',
                'description' => 'Environnement dédié à votre organisation.',
                'pricing_type' => 'fixed',
                'price' => 150000,
                'unit_label' => null,
                'max_quantity' => 1,
                'quota_key' => null,
                'quota_increment' => 0,
                'sort_order' => 2,
            ],
            [
                'slug' => 'marque-blanche',
                'name' => 'Marque blanche',
                'description' => 'Personnalisation de la plateforme aux couleurs de votre organisation.',
                'pricing_type' => 'fixed',
                'price' => 50000,
                'unit_label' => null,
                'max_quantity' => 1,
                'quota_key' => null,
                'quota_increment' => 0,
                'sort_order' => 3,
            ],
            [
                'slug' => 'sla-renforce',
                'name' => 'SLA renforcé (99,99 %)',
                'description' => 'Engagement de disponibilité renforcé.',
                'pricing_type' => 'fixed',
                'price' => 50000,
                'unit_label' => null,
                'max_quantity' => 1,
                'quota_key' => null,
                'quota_increment' => 0,
                'sort_order' => 4,
            ],
        ];

        foreach ($options as $option) {
            EnterpriseSubscriptionOption::firstOrCreate(
                ['slug' => $option['slug']],
                array_merge($option, ['uuid' => (string) Str::uuid(), 'is_active' => true])
            );
        }
    }
}
