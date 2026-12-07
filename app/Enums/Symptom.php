<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum Symptom: string
{
    use HasOptions;

    case NoStart = 'no_start';
    case ErrorCode = 'error_code';
    case InconsistentResults = 'inconsistent_results';
    case AbnormalNoise = 'abnormal_noise';
    case Leak = 'leak';
    case CycleStop = 'cycle_stop';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::NoStart => 'Ne démarre pas',
            self::ErrorCode => 'Message ou code d’erreur',
            self::InconsistentResults => 'Résultats incohérents',
            self::AbnormalNoise => 'Bruit anormal',
            self::Leak => 'Fuite',
            self::CycleStop => 'Arrêt en cours de cycle',
            self::Other => 'Autre',
        };
    }
}
