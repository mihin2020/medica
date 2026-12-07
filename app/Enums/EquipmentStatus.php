<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum EquipmentStatus: string
{
    use HasOptions;

    case InService = 'in_service';
    case Degraded = 'degraded';
    case Down = 'down';
    case OutOfService = 'out_of_service';

    public function label(): string
    {
        return match ($this) {
            self::InService => 'En service',
            self::Degraded => 'Fonctionnement dégradé',
            self::Down => 'En panne',
            self::OutOfService => 'Hors service',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::InService => 'success',
            self::Degraded => 'warning',
            self::Down => 'danger',
            self::OutOfService => 'neutral',
        };
    }
}
