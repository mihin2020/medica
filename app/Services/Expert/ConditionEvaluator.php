<?php

namespace App\Services\Expert;

use App\Enums\Criticality;
use App\Enums\Impact;
use App\Enums\Symptom;
use App\Models\DiagnosticQuestion;

/**
 * Évalue une condition {field, operator, value} sur des faits,
 * et produit la phrase de justification affichée au technicien.
 */
final class ConditionEvaluator
{
    public const OPERATORS = [
        'has' => 'est présent',
        'eq' => 'égal à',
        'neq' => 'différent de',
        'gte' => 'supérieur ou égal à',
        'lte' => 'inférieur ou égal à',
        'filled' => 'est renseigné',
    ];

    /** @var array<string, DiagnosticQuestion>|null */
    private ?array $questions = null;

    public function satisfied(array $condition, Facts $facts): bool
    {
        $actual = $facts->get($condition['field'] ?? '');
        $expected = $condition['value'] ?? null;

        return match ($condition['operator'] ?? 'eq') {
            'has' => is_array($actual) && in_array($expected, $actual, true),
            'eq' => $actual !== null && (string) $actual === (string) $expected,
            'neq' => $actual !== null && (string) $actual !== (string) $expected,
            'gte' => is_numeric($actual) && $actual >= $expected,
            'lte' => is_numeric($actual) && $actual <= $expected,
            'filled' => $actual !== null && $actual !== '' && $actual !== [],
            default => false,
        };
    }

    /** « Symptôme déclaré : ne démarre pas », « Réponse : voyant d'alimentation éteint »… */
    public function describe(array $condition): string
    {
        $field = $condition['field'] ?? '';
        $value = $condition['value'] ?? null;

        if ($field === 'symptom') {
            return 'Symptôme déclaré : '.mb_strtolower(Symptom::labelFor($value) ?? (string) $value);
        }
        if (str_starts_with($field, 'answer.')) {
            $q = $this->question(substr($field, 7));

            $fact = $q ? (collect($q->options)->firstWhere('value', $value)['fact'] ?? null) : null;

            return 'Réponse : '.($fact ?? ($q ? rtrim(mb_strtolower($q->label), ' ?').' : '.mb_strtolower($q->optionLabel($value)) : $value));
        }
        if ($field === 'impact') {
            return 'Impact déclaré : '.mb_strtolower(Impact::labelFor($value) ?? (string) $value);
        }
        if ($field === 'criticality') {
            return 'Criticité de l’équipement : '.mb_strtolower(Criticality::labelFor($value) ?? (string) $value);
        }
        if ($field === 'history.part_replaced_days') {
            return "Historique : pièce remplacée il y a {$value} jours ou moins";
        }
        if ($field === 'history.reports_60d') {
            return "Historique : au moins {$value} signalements en 60 jours";
        }
        if ($field === 'error_code') {
            return ($condition['operator'] ?? '') === 'filled' ? 'Un code d’erreur est affiché' : "Code d’erreur : {$value}";
        }
        if ($field === 'type') {
            return $value === 'question' ? 'Il s’agit d’une question' : 'Il s’agit d’un signalement';
        }

        return $field.' '.(self::OPERATORS[$condition['operator'] ?? 'eq'] ?? '').' '.$value;
    }

    /** Libellé lisible du champ, pour l'éditeur de règles. */
    public function fieldLabel(string $field): string
    {
        return match (true) {
            $field === 'symptom' => 'Symptôme',
            str_starts_with($field, 'answer.') => 'Réponse · '.mb_strtolower($this->question(substr($field, 7))?->label ?? substr($field, 7)),
            $field === 'impact' => 'Impact',
            $field === 'criticality' => 'Criticité',
            $field === 'error_code' => 'Code d’erreur',
            $field === 'type' => 'Type de demande',
            $field === 'history.part_replaced_days' => 'Historique · jours depuis le dernier remplacement de pièce',
            $field === 'history.reports_60d' => 'Historique · signalements sur 60 jours',
            default => $field,
        };
    }

    public function valueLabel(string $field, mixed $value): string
    {
        return match (true) {
            $field === 'symptom' => Symptom::labelFor($value) ?? (string) $value,
            str_starts_with($field, 'answer.') => $this->question(substr($field, 7))?->optionLabel($value) ?? (string) $value,
            $field === 'impact' => Impact::labelFor($value) ?? (string) $value,
            $field === 'criticality' => Criticality::labelFor($value) ?? (string) $value,
            default => (string) $value,
        };
    }

    private function question(string $key): ?DiagnosticQuestion
    {
        $this->questions ??= DiagnosticQuestion::query()->get()->keyBy('key')->all();

        return $this->questions[$key] ?? null;
    }
}
