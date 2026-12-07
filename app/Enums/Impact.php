<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum Impact: string
{
    use HasOptions;

    case FullStop = 'full_stop';
    case Degraded = 'degraded';
    case Minor = 'minor';

    public function label(): string
    {
        return match ($this) {
            self::FullStop => 'Arrêt complet',
            self::Degraded => 'Fonctionnement dégradé',
            self::Minor => 'Gêne mineure',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::FullStop => 'L’équipement ne peut plus être utilisé.',
            self::Degraded => 'Utilisable avec des limites.',
            self::Minor => 'Sans effet sur les analyses.',
        };
    }

    public function toArray(): array
    {
        return ['value' => $this->value, 'label' => $this->label(), 'description' => $this->description(), 'tone' => 'neutral'];
    }

    /** Effet sur l'état de l'équipement lorsqu'un signalement est créé. */
    public function equipmentStatus(): ?EquipmentStatus
    {
        return match ($this) {
            self::FullStop => EquipmentStatus::Down,
            self::Degraded => EquipmentStatus::Degraded,
            self::Minor => null,
        };
    }
}
