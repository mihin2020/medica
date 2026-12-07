<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class PreventivePlan extends Model
{
    use HasUuids;

    protected $fillable = [
        'equipment_id', 'operation', 'periodicity_months', 'last_done_at', 'next_due_at', 'reference', 'is_active',
    ];

    public const PERIODICITIES = [
        1 => 'Mensuelle',
        3 => 'Trimestrielle',
        6 => 'Semestrielle',
        12 => 'Annuelle',
    ];

    protected function casts(): array
    {
        return [
            'last_done_at' => 'date',
            'next_due_at' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    public function interventions(): HasMany
    {
        return $this->hasMany(Intervention::class);
    }

    public function getPeriodicityLabelAttribute(): string
    {
        return self::PERIODICITIES[$this->periodicity_months] ?? "Tous les {$this->periodicity_months} mois";
    }

    /** Jours restants avant l'échéance (négatif = en retard). */
    public function daysUntilDue(?Carbon $today = null): int
    {
        $today ??= Carbon::today();

        return (int) $today->diffInDays($this->next_due_at, false);
    }

    /** overdue | soon (≤ 15 j) | planned */
    public function dueState(int $soonDays = 15): string
    {
        $days = $this->daysUntilDue();

        return $days < 0 ? 'overdue' : ($days <= $soonDays ? 'soon' : 'planned');
    }

    /** Enregistre une réalisation et recalcule l'échéance suivante. */
    public function markDone(Carbon $date): void
    {
        $this->update([
            'last_done_at' => $date,
            'next_due_at' => $date->copy()->addMonthsNoOverflow($this->periodicity_months),
        ]);
    }
}
