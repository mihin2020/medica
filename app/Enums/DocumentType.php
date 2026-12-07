<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum DocumentType: string
{
    use HasOptions;

    case ServiceManual = 'service_manual';
    case UserManual = 'user_manual';
    case Datasheet = 'datasheet';
    case Procedure = 'procedure';
    case InterventionReport = 'intervention_report';
    case InstallationReport = 'installation_report';

    public function label(): string
    {
        return match ($this) {
            self::ServiceManual => 'Manuel de service',
            self::UserManual => 'Manuel d’utilisation',
            self::Datasheet => 'Fiche technique',
            self::Procedure => 'Procédure',
            self::InterventionReport => 'Rapport d’intervention',
            self::InstallationReport => 'Rapport d’installation',
        };
    }

    public function tone(): string
    {
        return 'info';
    }
}
