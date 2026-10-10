<?php

namespace Database\Seeders;

use App\Enums\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role as RoleModel;
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    /** Permissions par rôle (moindre privilège) : seules les écritures du référentiel et des disponibilités sont ouvertes. */
    public const PERMISSIONS = [
        'patient' => ['rendez-vous.book-own', 'documents.view-own'],
        'administratif' => ['referentiel.manage', 'agenda.view-any', 'rendez-vous.manage-any'],
        'praticien' => ['disponibilites.manage-own', 'agenda.view-own', 'rendez-vous.manage-own', 'dossier.access-own'],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (Role::cases() as $role) {
            $model = RoleModel::findOrCreate($role->value, 'web');

            $permissions = collect(self::PERMISSIONS[$role->value] ?? [])
                ->map(fn (string $name) => Permission::findOrCreate($name, 'web'));
            $model->syncPermissions($permissions);
        }
    }
}
