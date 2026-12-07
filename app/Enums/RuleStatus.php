<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum RuleStatus: string
{
    use HasOptions;

    case Draft = 'draft';
    case Review = 'review';
    case Validated = 'validated';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Brouillon',
            self::Review => 'En revue',
            self::Validated => 'Validée',
            self::Archived => 'Archivée',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Draft, self::Archived => 'neutral',
            self::Review => 'warning',
            self::Validated => 'success',
        };
    }
}
