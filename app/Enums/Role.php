<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum Role: string
{
    use HasOptions;

    case User = 'user';
    case Technician = 'technician';
    case Manager = 'manager';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::User => 'Utilisateur',
            self::Technician => 'Technicien',
            self::Manager => 'Responsable',
            self::Admin => 'Administrateur',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::User => 'neutral',
            self::Technician => 'info',
            self::Manager => 'purple',
            self::Admin => 'blue',
        };
    }
}
