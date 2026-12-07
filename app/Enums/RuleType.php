<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum RuleType: string
{
    use HasOptions;

    case Diagnostic = 'diagnostic';
    case Alert = 'alert';
    case Priority = 'priority';

    public function label(): string
    {
        return match ($this) {
            self::Diagnostic => 'Règles de diagnostic',
            self::Alert => 'Règles d’alerte',
            self::Priority => 'Règles de priorisation',
        };
    }
}
