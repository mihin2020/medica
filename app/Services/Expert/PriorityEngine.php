<?php

namespace App\Services\Expert;

use App\Enums\Priority;
use App\Enums\RuleType;
use App\Models\Rule;

/**
 * Règles de priorisation : la première règle validée dont toutes les
 * conditions sont satisfaites fixe la priorité (ordre des codes P-01, P-02…).
 */
class PriorityEngine
{
    public function __construct(private readonly ConditionEvaluator $evaluator) {}

    /** @return array{priority: Priority, rule: ?Rule} */
    public function propose(Facts $facts): array
    {
        $rules = Rule::query()->validated()->ofType(RuleType::Priority)->orderBy('code')->get();

        foreach ($rules as $rule) {
            $all = collect($rule->conditions)->every(fn ($c) => $this->evaluator->satisfied($c, $facts));
            if ($all && ($p = Priority::tryFrom($rule->actions['priority'] ?? ''))) {
                return ['priority' => $p, 'rule' => $rule];
            }
        }

        return ['priority' => Priority::Normal, 'rule' => null];
    }
}
