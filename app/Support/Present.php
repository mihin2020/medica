<?php

namespace App\Support;

use App\Models\Equipment;
use App\Models\MaintenanceRequest;
use App\Models\Organization;
use App\Models\PreventivePlan;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Mise en forme commune des données envoyées aux pages Vue :
 * mêmes libellés, mêmes badges, mêmes formats de date partout.
 */
final class Present
{
    public static function date(?Carbon $date): ?string
    {
        return $date?->format('d/m/Y');
    }

    public static function dateTime(?Carbon $date): ?string
    {
        return $date?->format('d/m/Y H:i');
    }

    /** « Aujourd’hui 07:42 », « Hier 16:30 », « Lun. 17/11 · 14:20 », « 02/10/2026 ». */
    public static function human(?Carbon $date): ?string
    {
        if (! $date) {
            return null;
        }
        if ($date->isToday()) {
            return 'Aujourd’hui '.$date->format('H:i');
        }
        if ($date->isYesterday()) {
            return 'Hier '.$date->format('H:i');
        }
        if ($date->greaterThan(Carbon::now()->subDays(7))) {
            return ucfirst($date->locale('fr')->isoFormat('ddd DD/MM')).' · '.$date->format('H:i');
        }

        return $date->format('d/m/Y');
    }

    /** Durée courte écoulée : « 2 h », « 1 j », « 15 min ». */
    public static function since(?Carbon $date): ?string
    {
        if (! $date) {
            return null;
        }
        $minutes = (int) $date->diffInMinutes(Carbon::now());

        return match (true) {
            $minutes < 60 => max($minutes, 1).' min',
            $minutes < 1440 => intdiv($minutes, 60).' h',
            default => intdiv($minutes, 1440).' j',
        };
    }

    public static function organization(?Organization $o): ?array
    {
        return $o ? [
            'id' => $o->id,
            'name' => $o->name,
            'short_name' => $o->short_name,
            'city' => $o->city,
            'label' => $o->display_name,
        ] : null;
    }

    public static function user(?User $u): ?array
    {
        return $u ? ['id' => $u->id, 'name' => $u->name, 'initials' => $u->initials(), 'role' => $u->role->label()] : null;
    }

    public static function equipmentSummary(?Equipment $e): ?array
    {
        if (! $e) {
            return null;
        }

        return [
            'id' => $e->id,
            'code' => $e->code,
            'name' => $e->name,
            'service' => $e->service,
            'category' => $e->relationLoaded('category') ? $e->category?->name : null,
            'organization' => $e->relationLoaded('organization') ? self::organization($e->organization) : null,
            'status' => $e->status->toArray(),
            'criticality' => $e->criticality->toArray(),
        ];
    }

    public static function requestRow(MaintenanceRequest $r): array
    {
        $analysis = $r->relationLoaded('latestAnalysis') ? $r->latestAnalysis : null;

        return [
            'id' => $r->id,
            'number' => $r->number,
            'type' => $r->type,
            'type_label' => $r->type === 'question' ? 'Question' : 'Signalement',
            'summary' => $r->summary,
            'priority' => $r->priority->toArray(),
            'status' => $r->status->toArray(),
            'since' => self::since($r->created_at),
            'created_at' => self::human($r->created_at),
            'equipment' => self::equipmentSummary($r->equipment),
            'organization' => self::organization($r->organization),
            'assignee' => $r->relationLoaded('assignee') ? self::user($r->assignee) : null,
            'expert' => self::expertBadge($r, $analysis),
        ];
    }

    /** Colonne « Système expert » de la liste des demandes. */
    public static function expertBadge(MaintenanceRequest $r, $analysis): ?array
    {
        if ($r->type === 'question') {
            return null;
        }
        if ($r->status->value === 'awaiting_info') {
            return ['label' => 'Questions en attente', 'tone' => 'neutral'];
        }
        if (! $analysis) {
            return ['label' => 'En cours', 'tone' => 'neutral'];
        }
        if (! $analysis->is_covered) {
            return ['label' => 'Non couvert', 'tone' => 'warning'];
        }
        $n = $analysis->rules_applicable;
        $label = $n.' hypothèse'.($n > 1 ? 's' : '');
        if ($analysis->decision === 'confirm') {
            return ['label' => $label.' · confirmée', 'tone' => 'success'];
        }
        if ($analysis->decision === 'reject') {
            return ['label' => $label.' · rejetée', 'tone' => 'neutral'];
        }

        return ['label' => $label, 'tone' => 'info'];
    }

    public static function plan(PreventivePlan $p): array
    {
        $days = $p->daysUntilDue();
        $state = $p->dueState();

        return [
            'id' => $p->id,
            'operation' => $p->operation,
            'periodicity_months' => $p->periodicity_months,
            'periodicity' => $p->periodicity_label,
            'last_done_at' => self::date($p->last_done_at),
            'next_due_at' => self::date($p->next_due_at),
            'next_due_iso' => $p->next_due_at->toDateString(),
            'reference' => $p->reference,
            'days' => $days,
            'state' => $state,
            'state_label' => match (true) {
                $days < 0 => 'En retard de '.abs($days).' j',
                $days === 0 => 'Aujourd’hui',
                $state === 'soon' => 'Dans '.$days.' j',
                default => 'Planifiée',
            },
            'tone' => match ($state) {
                'overdue' => 'danger',
                'soon' => 'warning',
                default => 'neutral',
            },
        ];
    }
}
