<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\User;

/**
 * Matrice des droits par rôle — reprise telle quelle de l'écran
 * « Administration › Droits par rôle » de la maquette.
 */
final class Permissions
{
    public const MATRIX = [
        'equipment.view' => ['label' => 'Consulter les équipements et documents', 'roles' => [Role::User, Role::Technician, Role::Manager, Role::Admin]],
        'requests.create' => ['label' => 'Signaler une anomalie, poser une question', 'roles' => [Role::User, Role::Technician, Role::Manager, Role::Admin]],
        'equipment.manage' => ['label' => 'Créer ou modifier un équipement', 'roles' => [Role::Technician, Role::Manager, Role::Admin]],
        'diagnosis.validate' => ['label' => 'Valider un diagnostic, enregistrer une intervention', 'roles' => [Role::Technician]],
        'rules.manage' => ['label' => 'Gérer les règles du système expert', 'roles' => [Role::Technician, Role::Admin]],
        'dashboard.view' => ['label' => 'Consulter le tableau de bord', 'roles' => [Role::Manager, Role::Admin]],
        'assistant.use' => ['label' => 'Interroger l’assistant documentaire (IA)', 'roles' => [Role::User, Role::Technician, Role::Manager, Role::Admin]],
        'users.manage' => ['label' => 'Gérer les comptes et les droits', 'roles' => [Role::Admin]],
    ];

    /**
     * Droits opérationnels déduits (non affichés dans la matrice) :
     * suivi des demandes et préventif par l'équipe technique et le responsable
     * (« le responsable ou le technicien peut modifier la priorité »).
     */
    public const DERIVED = [
        'requests.manage' => [Role::Technician, Role::Manager],
        'preventive.manage' => [Role::Technician, Role::Manager],
        'parts.manage' => [Role::Technician, Role::Manager, Role::Admin],
        'settings.manage' => [Role::Admin],
    ];

    public static function allows(User $user, string $ability): bool
    {
        if (! $user->is_active) {
            return false;
        }
        $roles = self::MATRIX[$ability]['roles'] ?? self::DERIVED[$ability] ?? [];

        return in_array($user->role, $roles, true);
    }

    /** @return array<string,bool> */
    public static function for(User $user): array
    {
        $abilities = array_merge(array_keys(self::MATRIX), array_keys(self::DERIVED));

        return array_combine($abilities, array_map(fn ($a) => self::allows($user, $a), $abilities));
    }

    public static function matrix(): array
    {
        return collect(self::MATRIX)->map(fn ($row, $key) => [
            'key' => $key,
            'label' => $row['label'],
            'roles' => collect(Role::cases())->mapWithKeys(fn (Role $r) => [$r->value => in_array($r, $row['roles'], true)])->all(),
        ])->values()->all();
    }

    /** Page d'accueil selon le rôle. */
    public static function home(User $user): string
    {
        return match ($user->role) {
            Role::Manager, Role::Admin => route('dashboard'),
            Role::Technician => route('requests.index'),
            Role::User => route('requests.index'),
        };
    }
}
