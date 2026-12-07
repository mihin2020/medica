<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum CheckResult: string
{
    use HasOptions;

    case Conform = 'conform';
    case NonConform = 'non_conform';
    case NotDone = 'not_done';

    public function label(): string
    {
        return match ($this) {
            self::Conform => 'Conforme',
            self::NonConform => 'Non conforme',
            self::NotDone => 'Non réalisée',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Conform => 'success',
            self::NonConform => 'danger',
            self::NotDone => 'neutral',
        };
    }
}
