<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Election;
use App\Models\Organization;
use App\Models\User;
use App\Services\RoleService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Régression : category_id (CreateCandidateRequest) vérifiait seulement que
 * la catégorie EXISTE quelque part sur la plateforme, jamais qu'elle
 * appartient à L'ÉLECTION du candidat créé. Un candidat pouvait donc être
 * assigné à une catégorie d'une élection totalement différente. Trouvé en
 * rendant election_id obligatoire sur Category (plus de catégorie globale) —
 * cette validation devait de toute façon être resserrée pour rester cohérente
 * (2026-07-18).
 */
class CandidateCategoryScopingTest extends TestCase
{
    use RefreshDatabase;

    private function actingOwner(Organization $organization): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $organization->update(['owner_user_id' => $user->id]);
        $organization->users()->attach($user->id, [
            'role_slug' => 'owner',
            'status' => 'active',
            'joined_at' => now(),
        ]);
        RoleService::assignRoleToUser($user, 'organization_owner');
        Sanctum::actingAs($user);

        return $user;
    }

    public function test_categorie_dune_autre_election_est_refusee(): void
    {
        $org = Organization::factory()->create();
        $this->actingOwner($org);

        $election = Election::factory()->create(['organization_id' => $org->id, 'has_categories' => true]);
        $autreElection = Election::factory()->create(['organization_id' => $org->id, 'has_categories' => true]);

        $categorieAutreElection = Category::create([
            'uuid' => (string) Str::uuid(),
            'election_id' => $autreElection->id,
            'name' => 'Catégorie étrangère',
            'slug' => 'categorie-etrangere',
            'status' => 'active',
        ]);

        $response = $this->postJson("/api/v1/elections/{$election->uuid}/candidates", [
            'full_name' => 'Jean Test',
            'category_id' => $categorieAutreElection->uuid,
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('category_id');
    }

    public function test_categorie_de_la_meme_election_est_acceptee(): void
    {
        $org = Organization::factory()->create();
        $this->actingOwner($org);

        $election = Election::factory()->create(['organization_id' => $org->id, 'has_categories' => true]);

        $categorie = Category::create([
            'uuid' => (string) Str::uuid(),
            'election_id' => $election->id,
            'name' => 'Bonne catégorie',
            'slug' => 'bonne-categorie',
            'status' => 'active',
        ]);

        $response = $this->postJson("/api/v1/elections/{$election->uuid}/candidates", [
            'full_name' => 'Jean Test',
            'email' => 'jean.test@example.com',
            'category_id' => $categorie->uuid,
        ]);

        $response->assertCreated();
        $this->assertDatabaseHas('candidates', [
            'full_name' => 'Jean Test',
            'category_id' => $categorie->id,
        ]);
    }

    public function test_les_pages_publiques_de_categories_retournent_la_banniere_sans_chargement_implicite(): void
    {
        $org = Organization::factory()->create();
        $this->actingOwner($org);
        $election = Election::factory()->create([
            'organization_id' => $org->id,
            'has_categories' => true,
        ]);
        Storage::fake('public');
        $bannerPath = 'categories/banners/category-banner.jpg';
        Storage::disk('public')->put($bannerPath, 'image-content');
        $category = Category::create([
            'uuid' => (string) Str::uuid(),
            'election_id' => $election->id,
            'name' => 'Catégorie photo',
            'slug' => 'categorie-photo',
            'banner' => $bannerPath,
            'status' => 'active',
        ]);

        $listResponse = $this->getJson("/api/v1/elections/{$election->uuid}/with-categories");
        $listResponse->assertOk();
        $this->assertSame(Storage::disk('public')->url($bannerPath), $listResponse->json('categories.0.banner'));

        $dashboardResponse = $this->getJson("/api/v1/elections/{$election->uuid}/categories");
        $dashboardResponse->assertOk();
        $this->assertSame(Storage::disk('public')->url($bannerPath), $dashboardResponse->json('data.0.banner'));

        $detailsResponse = $this->getJson("/api/v1/elections/{$election->uuid}/categories/{$category->uuid}");
        $detailsResponse->assertOk();
        $this->assertSame(Storage::disk('public')->url($bannerPath), $detailsResponse->json('category.banner'));
    }

    public function test_creation_de_categorie_recoit_et_stocke_le_fichier_banner(): void
    {
        $org = Organization::factory()->create();
        $this->actingOwner($org);
        $election = Election::factory()->create([
            'organization_id' => $org->id,
            'has_categories' => true,
        ]);
        Storage::fake('public');

        $response = $this->post("/api/v1/elections/{$election->uuid}/create-categories", [
            'name' => 'Catégorie avec image',
            'color' => '#654321',
            'banner' => UploadedFile::fake()->image('categorie.jpg'),
        ]);

        $response->assertCreated();
        $category = Category::where('election_id', $election->id)->firstOrFail();
        $this->assertNotEmpty($category->banner);
        Storage::disk('public')->assertExists($category->banner);
        $this->assertSame(Storage::disk('public')->url($category->banner), $response->json('data.banner'));
    }
}
