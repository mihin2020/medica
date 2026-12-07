<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum InterventionResult: string
{
    use HasOptions;

    case Resolved = 'resolved';
    case Partial = 'partial';
    case Unresolved = 'unresolved';

    public function label(): string
    {
        return match ($this) {
            self::Resolved => 'Résolu',
            self::Partial => 'Partiellement résolu',
            self::Unresolved => 'Non résolu',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Resolved => 'L’équipement fonctionne normalement.',
            self::Partial => 'Suivi nécessaire.',
            self::Unresolved => 'Nouvelle intervention à prévoir.',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Resolved => 'success',
            self::Partial => 'warning',
            self::Unresolved => 'danger',
        };
    }

    public function toArray(): array
    {
        return ['value' => $this->value, 'label' => $this->label(), 'description' => $this->description(), 'tone' => $this->tone()];
    }
}
