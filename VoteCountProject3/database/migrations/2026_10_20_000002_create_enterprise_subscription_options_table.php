<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enterprise_subscription_options', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('slug', 100)->unique();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->enum('pricing_type', ['fixed', 'per_unit'])->default('fixed');
            $table->decimal('price', 12, 2)->default(0);
            $table->string('unit_label', 60)->nullable();
            $table->unsignedInteger('max_quantity')->default(1);
            $table->string('quota_key', 40)->nullable();
            $table->unsignedInteger('quota_increment')->default(0);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestampsTz();
            $table->index(['is_active', 'sort_order']);
        });

        $now = now();
        DB::table('enterprise_subscription_options')->insert([
            [
                'uuid' => (string) Str::uuid(), 'slug' => 'stockage-supplementaire',
                'name' => 'Stockage supplémentaire',
                'description' => 'Ajoute une tranche de 10 Go au stockage inclus dans Enterprise.',
                'pricing_type' => 'per_unit', 'price' => 2500,
                'unit_label' => 'par tranche de 10 Go / 30 jours', 'max_quantity' => 990,
                'quota_key' => 'max_storage_gb', 'quota_increment' => 10,
                'is_active' => true, 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now,
            ],
            [
                'uuid' => (string) Str::uuid(), 'slug' => 'hebergement-dedie',
                'name' => 'Hébergement dédié',
                'description' => 'Environnement dédié à votre organisation.',
                'pricing_type' => 'fixed', 'price' => 150000, 'unit_label' => null,
                'max_quantity' => 1, 'quota_key' => null, 'quota_increment' => 0,
                'is_active' => true, 'sort_order' => 2, 'created_at' => $now, 'updated_at' => $now,
            ],
            [
                'uuid' => (string) Str::uuid(), 'slug' => 'marque-blanche',
                'name' => 'Marque blanche',
                'description' => 'Personnalisation de la plateforme aux couleurs de votre organisation.',
                'pricing_type' => 'fixed', 'price' => 50000, 'unit_label' => null,
                'max_quantity' => 1, 'quota_key' => null, 'quota_increment' => 0,
                'is_active' => true, 'sort_order' => 3, 'created_at' => $now, 'updated_at' => $now,
            ],
            [
                'uuid' => (string) Str::uuid(), 'slug' => 'sla-renforce',
                'name' => 'SLA renforcé (99,99 %)',
                'description' => 'Engagement de disponibilité renforcé.',
                'pricing_type' => 'fixed', 'price' => 50000, 'unit_label' => null,
                'max_quantity' => 1, 'quota_key' => null, 'quota_increment' => 0,
                'is_active' => true, 'sort_order' => 4, 'created_at' => $now, 'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('enterprise_subscription_options');
    }
};
