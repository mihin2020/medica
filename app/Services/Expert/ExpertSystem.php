<?php

namespace App\Services\Expert;

use App\Enums\DocumentType;
use App\Enums\RuleType;
use App\Models\Analysis;
use App\Models\DiagnosticQuestion;
use App\Models\Document;
use App\Models\Equipment;
use App\Models\Intervention;
use App\Models\MaintenanceRequest;
use App\Models\Rule;
use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Mécanisme intelligent à base de règles explicites.
 *
 * Principes (cahier des charges) :
 *  - une hypothèse n'est proposée que si elle est justifiée par des faits déclarés ;
 *  - une règle contredite par un fait connu n'est jamais retenue ;
 *  - sans règle applicable, le système le dit et passe la main au technicien ;
 *  - les hypothèses ne sont pas un diagnostic : le technicien décide.
 */
class ExpertSystem
{
    public function __construct(private readonly ConditionEvaluator $evaluator) {}

    public static function rulesetVersion(): string
    {
        return (string) Setting::get('ruleset_version', '1.0');
    }

    /** Règles de diagnostic validées pour la famille de l'équipement. */
    public function diagnosticRules(?string $categoryId): Collection
    {
        return Rule::query()
            ->validated()
            ->ofType(RuleType::Diagnostic)
            ->where(fn ($q) => $q->whereNull('category_id')->orWhere('category_id', $categoryId))
            ->orderBy('code')
            ->get();
    }

    /**
     * Questions complémentaires utiles : celles dont la réponse peut départager
     * les règles compatibles avec les symptômes choisis.
     *
     * @param  list<string>  $symptoms
     */
    public function questionsFor(?Equipment $equipment, array $symptoms): Collection
    {
        if (! $equipment || $symptoms === []) {
            return collect();
        }

        $keys = $this->diagnosticRules($equipment->category_id)
            ->filter(function (Rule $rule) use ($symptoms) {
                $required = collect($rule->conditions)->where('field', 'symptom')->pluck('value');

                return $required->isNotEmpty() && $required->every(fn ($s) => in_array($s, $symptoms, true));
            })
            ->flatMap(fn (Rule $rule) => collect($rule->conditions)
                ->filter(fn ($c) => str_starts_with($c['field'], 'answer.'))
                ->map(fn ($c) => substr($c['field'], 7)))
            ->unique()
            ->values();

        return DiagnosticQuestion::query()->whereIn('key', $keys)->orderBy('position')->get();
    }

    public function analyse(MaintenanceRequest $request): Analysis
    {
        $request->loadMissing('equipment.documents');
        $facts = Facts::fromRequest($request);
        $rules = $this->diagnosticRules($request->equipment?->category_id);

        $candidates = $rules
            ->map(fn (Rule $rule) => $this->evaluate($rule, $facts))
            ->filter(fn ($r) => $r['applicable'])
            ->sortBy([['satisfied', 'desc'], ['ratio', 'desc']])
            ->values();

        return DB::transaction(function () use ($request, $rules, $candidates, $facts) {
            $analysis = Analysis::create([
                'maintenance_request_id' => $request->id,
                'ruleset_version' => self::rulesetVersion(),
                'rules_evaluated' => $rules->count(),
                'rules_applicable' => $candidates->count(),
                'is_covered' => $candidates->isNotEmpty(),
                'history_notes' => $this->historyNotes($request, $facts),
                'sources' => [],
            ]);

            $sources = [];
            foreach ($candidates as $i => $candidate) {
                /** @var Rule $rule */
                $rule = $candidate['rule'];
                $justification = $candidate['justification'];
                if ($facts->history['last_parts'] && $facts->history['part_replaced_days'] !== null && $facts->history['part_replaced_days'] <= 90) {
                    $justification[] = 'Historique : '.mb_strtolower(mb_substr($facts->history['last_parts'], 0, 1)).mb_substr($facts->history['last_parts'], 1).' déjà remplacé le '.$facts->history['last_parts_date'];
                }

                $hypothesis = $analysis->hypotheses()->create([
                    'rule_id' => $rule->id,
                    'rule_code' => $rule->code,
                    'rule_version' => $rule->version,
                    'rank' => $i + 1,
                    'title' => $rule->title,
                    'satisfied' => $candidate['satisfied'],
                    'total' => $candidate['total'],
                    'justification' => $justification,
                ]);

                foreach ($rule->actions['checks'] ?? [] as $check) {
                    $document = $this->resolveDocument($request->equipment, $check['document_type'] ?? null);
                    $reference = $this->referenceLabel($check);
                    $hypothesis->checks()->create(['label' => $check['label'], 'reference' => $reference]);

                    if ($reference) {
                        $sources[$reference] = [
                            'label' => $reference,
                            'section' => $check['section'] ?? null,
                            'page' => $check['page'] ?? null,
                            'document_id' => $document?->id,
                        ];
                    }
                }
            }

            $analysis->update(['sources' => array_values($sources)]);

            return $analysis->load('hypotheses.checks');
        });
    }

    /** @return array{rule:Rule, applicable:bool, satisfied:int, total:int, ratio:float, justification:list<string>} */
    public function evaluate(Rule $rule, Facts $facts): array
    {
        $satisfied = 0;
        $contradicted = false;
        $symptomsOk = true;
        $justification = [];

        foreach ($rule->conditions as $condition) {
            $ok = $this->evaluator->satisfied($condition, $facts);
            $known = $this->isKnown($condition['field'], $facts);

            if ($ok) {
                $satisfied++;
                $justification[] = $this->evaluator->describe($condition);
            } elseif ($condition['field'] === 'symptom') {
                $symptomsOk = false;
            } elseif ($known) {
                $contradicted = true;
            }
        }

        $total = max(count($rule->conditions), 1);

        return [
            'rule' => $rule,
            'applicable' => $symptomsOk && ! $contradicted && $satisfied > 0 && $satisfied / $total >= 0.5,
            'satisfied' => $satisfied,
            'total' => $total,
            'ratio' => $satisfied / $total,
            'justification' => $justification,
        ];
    }

    /** Un fait est « connu » s'il a été renseigné (« je ne sais pas » n'est pas une réponse). */
    private function isKnown(string $field, Facts $facts): bool
    {
        $value = $facts->get($field);

        return $value !== null && $value !== '' && $value !== 'unknown';
    }

    private function historyNotes(MaintenanceRequest $request, Facts $facts): array
    {
        if (! $request->equipment_id) {
            return [];
        }

        $notes = Intervention::query()
            ->where('equipment_id', $request->equipment_id)
            ->where('performed_at', '>=', Carbon::today()->subDays(120))
            ->with('technician')
            ->latest('performed_at')
            ->limit(3)
            ->get()
            ->map(fn (Intervention $i) => $i->performed_at->format('d/m/Y').' : '
                .($i->type === 'preventive' ? 'maintenance préventive' : mb_strtolower(rtrim($i->diagnosis ?: $i->operations, '.')))
                .' ('.($i->type === 'preventive' ? 'conforme' : 'intervention clôturée').', '.$i->technician->name.').')
            ->all();

        if ($facts->history['reports_60d'] >= 2) {
            $notes[] = $facts->history['reports_60d'].' signalements sur cet équipement au cours des 60 derniers jours.';
        }

        return $notes;
    }

    private function resolveDocument(?Equipment $equipment, ?string $type): ?Document
    {
        if (! $equipment || ! $type) {
            return null;
        }

        return $equipment->documents->first(fn (Document $d) => $d->type->value === $type);
    }

    private function referenceLabel(array $check): ?string
    {
        if (empty($check['document_type'])) {
            return $check['reference'] ?? null;
        }

        $label = DocumentType::labelFor($check['document_type']) ?? $check['document_type'];

        return $label.(isset($check['page']) ? ' p. '.$check['page'] : '').(! empty($check['detail']) ? ', '.$check['detail'] : '');
    }
}
