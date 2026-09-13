<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $this->seedPermissions();
        $this->seedRoles();

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    private function seedPermissions(): void
    {
        foreach ($this->permissions() as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }
    }

    private function permissions(): array
    {
        return [
            // Users
            'view users',
            'create users',
            'edit users',
            'delete users',
            'manage users',

            // Organizations
            'view organizations',
            'create organizations',
            'edit organizations',
            'delete organizations',
            'manage organizations',

            // Elections
            'view elections',
            'create elections',
            'edit elections',
            'delete elections',
            'manage elections',
            'publish elections',
            'end elections',
            'archive elections',

            // Candidates
            'view candidates',
            'create candidates',
            'edit candidates',
            'delete candidates',
            'approve candidates',
            'view candidate applications',

            // Electors
            'manage electors',
            'view electors',
            'import electors',
            'edit electors',
            'delete electors',
            'block electors',

            // Votes
            'view votes',
            'audit votes',
            'verify votes',
            'invalid votes',

            // Results
            'view results',
            'export results',
            'publish results',

            // Payments
            'view payments',
            'process payments',
            'refund payments',
            'configure payments',

            // Withdrawals & KYC organisation
            'submit organization kyc',
            'review organization kyc',
            'request withdrawals',
            'view withdrawals',
            'approve withdrawals',

            // Analytics
            'view analytics',
            'export analytics',

            // Settings
            'view settings',
            'edit settings',
            'manage system',

            // Audit
            'view audit logs',
            'delete audit logs',

            // Security
            'view security alerts',
            'manage security alerts',

            // Categories
            'manage categories',
            'view categories',

            // Roles
            'view roles',
            'create roles',
            'edit roles',
            'delete roles',
            'manage roles',

            // Permissions
            'view permissions',
            'create permissions',
            'edit permissions',
            'delete permissions',
            'manage permissions',

            //plan d'abonnement
            'manage subscription plans',
            'view subscription plans',
        ];
    }

    private function seedRoles(): void
    {
        $this->createRole('super_admin', Permission::all()->pluck('name')->all());
        $this->createRole('admin', [
            'view users',
            'create users',
            'edit users',
            'view organizations',
            'create organizations',
            'edit organizations',
            'view elections',
            'create elections',
            'edit elections',
            'manage elections',
            'publish elections',
            'view candidates',
            'create candidates',
            'edit candidates',
            'delete candidates',
            'approve candidates',
            'view candidate applications',
            'view electors',
            'import electors',
            'edit electors',
            'delete electors',
            'view votes',
            'audit votes',
            'view results',
            'export results',
            'publish results',
            'view payments',
            'view analytics',
            'view settings',
            'view security alerts',
            'manage categories',
            'view categories',
            'manage subscription plans',
            'view subscription plans',
            'manage electors',
            'view audit logs',
        ]);
        $this->createRole('organization_owner', [
            'view users',
            'create users',
            'edit users',
            'manage electors',
            'delete users',
            'view organizations',
            'create organizations',
            'edit organizations',
            'view elections',
            'create elections',
            'edit elections',
            'delete elections',
            'manage elections',
            'publish elections',
            'view candidates',
            'create candidates',
            'edit candidates',
            'delete candidates',
            'approve candidates',
            'view electors',
            'import electors',
            'edit electors',
            'delete electors',
            'view votes',
            'view results',
            'export results',
            'view payments',
            'process payments',
            'submit organization kyc',
            'request withdrawals',
            'view withdrawals',
            'view analytics',
            'view settings',
            'view security alerts',
            'manage categories',
            'view categories',
            'view subscription plans',
            'view audit logs',
        ]);
        $this->createRole('election_manager', [
            'view elections',
            'edit elections',
            'manage elections',
            'view candidates',
            'create candidates',
            'edit candidates',
            'delete candidates',
            'approve candidates',
            'view candidate applications',
            'view electors',
            'import electors',
            'edit electors',
            'delete electors',
            'view votes',
            'view results',
            'view categories',
            'manage electors',
        ]);
        $this->createRole('jury', [
            'view elections',
            'view candidates',
            'view votes',
            'view results',
        ]);
        $this->createRole('observer', [
            'view elections',
            'view results',
        ]);

        // Candidat role — assigné automatiquement (CandidateAccountLinkService)
        // dès qu'un candidat créé/approuvé correspond par email à un compte
        // existant, ou rétroactivement à l'inscription si le compte est créé après.
        $this->createRole('candidat', [
            'view elections',
            'view candidates',
            'view results',
        ]);

        $this->createRole('voter', [
            'view elections',
            'view results',
        ]);

        // User role — utilisateur standard nouvellement inscrit
        // Peut créer sa propre organisation (devient ensuite organization_owner)
        $this->createRole('user', [
            'view elections',
            'view organizations',
            'view results',
            'create organizations',
            'view subscription plans'
        ]);
    }

    private function createRole(string $name, array $permissions): void
    {
        $role = Role::firstOrCreate([
            'name' => $name,
            'guard_name' => 'web',
        ]);

        $role->syncPermissions($permissions);
    }
}
