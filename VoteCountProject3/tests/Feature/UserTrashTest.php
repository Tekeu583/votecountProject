<?php

namespace Tests\Feature;

use App\Models\TrashRecord;
use App\Models\User;
use App\Services\RoleService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserTrashTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_suppression_dun_utilisateur_alimente_la_corbeille(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create();
        RoleService::assignRoleToUser($admin, 'super_admin');
        $deletedUser = User::factory()->create();
        Sanctum::actingAs($admin);

        $response = $this->deleteJson("/api/v1/users/{$deletedUser->uuid}");

        $response->assertOk();
        $this->assertSoftDeleted('users', ['id' => $deletedUser->id]);
        $this->assertDatabaseHas('trash_records', [
            'entity_type' => User::class,
            'entity_id' => $deletedUser->id,
            'deleted_by' => $admin->id,
            'owner_user_id' => $deletedUser->id,
        ]);

        $this->assertNotNull(
            TrashRecord::where('entity_type', User::class)
                ->where('entity_id', $deletedUser->id)
                ->first()
        );
    }
}