<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Comptes de démonstration (données fictives, développement et recette uniquement).
 * Identifiants documentés dans le README.
 */
class DemoStaffSeeder extends Seeder
{
    public const PASSWORD = 'Demo-MedLink-2026!';

    /** Secret TOTP commun aux comptes déjà enrôlés (à saisir dans une application d'authentification). */
    public const TOTP_SECRET = 'JBSWY3DPEHPK3PXP';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Les comptes de démonstration sont interdits en production.');
        }

        $accounts = [
            ['dsi@demo.medlink.tn', 'Hichem Mrad', Role::Dsi, 'mfa' => true],
            ['admin.sousse@demo.medlink.tn', 'Rania Chaabane', Role::Administratif, 'mfa' => true],
            ['admin.sfax@demo.medlink.tn', 'Walid Ayari', Role::Administratif, 'mfa' => true],
            ['admin.temporaire@demo.medlink.tn', 'Ines Jlassi', Role::Administratif, 'mfa' => true, 'temporary' => true],
            ['dr.benali@demo.medlink.tn', 'Dr Mehdi Ben Ali', Role::Praticien, 'mfa' => true],
            ['dr.haddad@demo.medlink.tn', 'Dr Sonia Haddad', Role::Praticien, 'mfa' => true],
            ['praticien.sans-mfa@demo.medlink.tn', 'Dr Anis Toumi', Role::Praticien, 'mfa' => false],
            ['patient@demo.medlink.tn', 'Sami Kefi', Role::Patient, 'mfa' => false],
        ];

        foreach ($accounts as $account) {
            [$email, $name, $role] = $account;

            $user = User::updateOrCreate(['email' => $email], [
                'name' => $name,
                'password' => self::PASSWORD,
                'status' => UserStatus::Active,
                'must_change_password' => $account['temporary'] ?? false,
            ]);

            $user->forceFill([
                'email_verified_at' => $user->email_verified_at ?? now(),
                'two_factor_secret' => $account['mfa'] ? encrypt(self::TOTP_SECRET) : null,
                'two_factor_recovery_codes' => $account['mfa'] ? encrypt(json_encode($this->recoveryCodes())) : null,
                'two_factor_confirmed_at' => $account['mfa'] ? now() : null,
            ])->save();

            $user->syncRoles([$role->value]);
        }

        Patient::updateOrCreate(['record_number' => 'ML-000100'], [
            'first_name' => 'Sami',
            'last_name' => 'Kefi',
            'birth_date' => '1992-04-08',
            'user_id' => User::where('email', 'patient@demo.medlink.tn')->value('id'),
            'consent_at' => now(),
            'consent_version' => config('medlink.consent_version'),
            'identite_controlee_le' => now(),
        ]);
    }

    /**
     * @return list<string>
     */
    private function recoveryCodes(): array
    {
        return array_map(fn (): string => Str::random(10).'-'.Str::random(10), range(1, 8));
    }
}
