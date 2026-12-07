<?php

namespace App\Enums\Concerns;

/**
 * Fournit au front-end la liste {value, label, tone} d'une énumération.
 */
trait HasOptions
{
    public static function options(): array
    {
        return array_map(fn (self $case) => $case->toArray(), self::cases());
    }

    public function toArray(): array
    {
        return [
            'value' => $this->value,
            'label' => $this->label(),
            'tone' => method_exists($this, 'tone') ? $this->tone() : 'neutral',
        ];
    }

    public static function labelFor(?string $value): ?string
    {
        return $value === null ? null : self::tryFrom($value)?->label();
    }
}
