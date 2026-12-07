<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum RequestStatus: string
{
    use HasOptions;

    case New = 'new';
    case Analysing = 'analysing';
    case AwaitingInfo = 'awaiting_info';
    case Assigned = 'assigned';
    case InProgress = 'in_progress';
    case Resolved = 'resolved';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Nouvelle',
            self::Analysing => 'En analyse',
            self::AwaitingInfo => 'En attente d’information',
            self::Assigned => 'Transmise au technicien',
            self::InProgress => 'En intervention',
            self::Resolved => 'Résolue',
            self::Cancelled => 'Annulée',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::New, self::Analysing, self::Cancelled => 'neutral',
            self::AwaitingInfo => 'warning',
            self::Assigned => 'info',
            self::InProgress => 'purple',
            self::Resolved => 'success',
        };
    }

    public function isOpen(): bool
    {
        return ! in_array($this, [self::Resolved, self::Cancelled], true);
    }

    /** @return list<self> */
    public static function open(): array
    {
        return array_values(array_filter(self::cases(), fn (self $s) => $s->isOpen()));
    }

    /**
     * Transitions autorisées : le workflow ne peut pas revenir en arrière
     * arbitrairement (ex. une demande résolue ne repasse pas « Nouvelle »).
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::New => [self::Analysing, self::AwaitingInfo, self::Assigned, self::InProgress, self::Resolved, self::Cancelled],
            self::Analysing => [self::AwaitingInfo, self::Assigned, self::InProgress, self::Resolved, self::Cancelled],
            self::AwaitingInfo => [self::Assigned, self::InProgress, self::Resolved, self::Cancelled],
            self::Assigned => [self::AwaitingInfo, self::InProgress, self::Resolved, self::Cancelled],
            self::InProgress => [self::AwaitingInfo, self::Assigned, self::Resolved],
            self::Resolved => [self::Assigned], // réouverture
            self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }
}
