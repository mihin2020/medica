<?php

namespace App\Http\Controllers;

use App\Enums\Criticality;
use App\Enums\DocumentType;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\RuleStatus;
use App\Enums\RuleType;
use App\Enums\Symptom;
use App\Models\AuditLog;
use App\Models\DiagnosticQuestion;
use App\Models\EquipmentCategory;
use App\Models\Rule;
use App\Models\RuleFeedback;
use App\Services\Expert\ConditionEvaluator;
use App\Services\Expert\ExpertSystem;
use App\Services\RequestWorkflow;
use App\Support\Present;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule as V;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RuleController extends Controller
{
    public function __construct(private readonly ConditionEvaluator $evaluator) {}

    public function index(Request $request): Response
    {
        $tab = in_array($request->query('tab'), ['diagnostic', 'alert', 'priority', 'feedback'], true) ? $request->query('tab') : 'diagnostic';
        $search = trim((string) $request->query('search', ''));

        $rules = $tab === 'feedback' ? collect() : Rule::query()
            ->where('type', $tab)
            ->with('category')
            ->withCount('hypotheses')
            ->when($search, fn ($q) => $q->where(fn ($w) => $w->where('code', 'like', "%{$search}%")
                ->orWhere('title', 'like', "%{$search}%")->orWhere('summary', 'like', "%{$search}%")))
            ->where('status', '!=', RuleStatus::Archived)
            ->orderBy('code')->get();

        $selectedId = (Str::isUuid($request->query('rule')) ? $request->query('rule') : null) ?: $rules->first()?->id;
        $selected = $selectedId ? Rule::query()->with(['category', 'validator', 'versions.user'])->withCount('hypotheses')->find($selectedId) : null;

        return Inertia::render('Rules/Index', [
            'tab' => $tab,
            'search' => $search,
            'counts' => [
                'diagnostic' => Rule::query()->ofType(RuleType::Diagnostic)->where('status', '!=', RuleStatus::Archived)->count(),
                'alert' => Rule::query()->ofType(RuleType::Alert)->count(),
                'priority' => Rule::query()->ofType(RuleType::Priority)->count(),
                'feedback' => RuleFeedback::query()->where('is_processed', false)->count(),
            ],
            'rules' => $rules->map(fn (Rule $r) => $this->listItem($r)),
            'selected' => $selected ? $this->detail($selected) : null,
            'feedback' => $tab === 'feedback' ? RuleFeedback::query()->with(['rule', 'user', 'request'])->latest()->limit(50)->get()->map(fn ($f) => [
                'id' => $f->id, 'verdict' => RuleFeedback::VERDICTS[$f->verdict] ?? $f->verdict, 'verdict_value' => $f->verdict,
                'comment' => $f->comment, 'user' => $f->user?->name, 'when' => Present::human($f->created_at),
                'rule' => $f->rule ? ['id' => $f->rule->id, 'code' => $f->rule->code, 'title' => $f->rule->title, 'type' => $f->rule->type->value] : null,
                'request' => $f->request?->number, 'is_processed' => $f->is_processed,
            ]) : [],
            'options' => $this->editorOptions(),
            'rulesetVersion' => ExpertSystem::rulesetVersion(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, true);
        $rule = DB::transaction(function () use ($data, $request) {
            $rule = Rule::create($data + [
                'status' => RuleStatus::Draft,
                'version_major' => 0,
                'version_minor' => 1,
                'created_by' => $request->user()->id,
            ]);
            $this->snapshot($rule, 'Création', $request);

            return $rule;
        });
        AuditLog::record('rule.created', "Règle {$rule->code} créée (brouillon)", $rule);

        return redirect()->route('rules.index', ['tab' => $rule->type->value, 'rule' => $rule->id])->with('success', "Règle {$rule->code} créée en brouillon.");
    }

    /** Toute modification crée une nouvelle version ; l'ancienne reste consultable. */
    public function update(Request $request, Rule $rule): RedirectResponse
    {
        $data = $this->validated($request, false, $rule);
        $note = $request->validate(['change_note' => ['nullable', 'string', 'max:255']])['change_note'] ?? null;

        DB::transaction(function () use ($rule, $data, $request, $note) {
            $rule->fill($data);
            $rule->version_minor++;
            if ($rule->status === RuleStatus::Validated) {
                // La personne qui enregistre une règle en service en assume la validation experte.
                $rule->validated_by = $request->user()->id;
                $rule->validated_at = now();
                RequestWorkflow::bumpRulesetVersion();
            }
            $rule->save();
            $this->snapshot($rule, $note ?: 'Nouvelle version', $request);
        });
        AuditLog::record('rule.updated', "Règle {$rule->code} : nouvelle version {$rule->version}", $rule);

        return back()->with('success', "Version {$rule->version} enregistrée.");
    }

    public function status(Request $request, Rule $rule): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', V::enum(RuleStatus::class)]]);
        $target = RuleStatus::from($data['status']);
        if ($target === $rule->status) {
            return back();
        }

        DB::transaction(function () use ($rule, $target, $request) {
            if ($target === RuleStatus::Validated) {
                if ($rule->version_major === 0) {
                    $rule->version_major = 1;
                    $rule->version_minor = 0;
                }
                $rule->validated_by = $request->user()->id;
                $rule->validated_at = now();
            }
            $wasValidated = $rule->status === RuleStatus::Validated;
            $rule->status = $target;
            $rule->save();
            if ($target === RuleStatus::Validated || $wasValidated) {
                RequestWorkflow::bumpRulesetVersion();
            }
            $this->snapshot($rule, 'Statut : '.$target->label(), $request);
        });
        AuditLog::record('rule.status', "Règle {$rule->code} : {$target->label()}", $rule);

        return back()->with('success', "Règle {$rule->code} : {$target->label()}.");
    }

    public function processFeedback(RuleFeedback $feedback): RedirectResponse
    {
        $feedback->update(['is_processed' => true]);

        return back()->with('success', 'Retour marqué comme traité.');
    }

    private function validated(Request $request, bool $creating, ?Rule $rule = null): array
    {
        $data = $request->validate([
            'code' => [$creating ? 'required' : 'prohibited', 'string', 'max:20', 'regex:/^[A-Z]{1,3}(-[A-Z]{2,4})?-\d{2,3}$/', 'unique:rules,code'],
            'type' => [$creating ? 'required' : 'prohibited', V::enum(RuleType::class)],
            'category_id' => ['nullable', 'exists:equipment_categories,id'],
            'title' => ['required', 'string', 'max:255'],
            'conditions' => ['required', 'array', 'min:1', 'max:10'],
            'conditions.*.field' => ['required', 'string', 'max:60'],
            'conditions.*.operator' => ['required', V::in(array_keys(ConditionEvaluator::OPERATORS))],
            'conditions.*.value' => ['nullable', 'string', 'max:60'],
            'checks' => ['nullable', 'array', 'max:10'],
            'checks.*.label' => ['required', 'string', 'max:255'],
            'checks.*.document_type' => ['nullable', V::enum(DocumentType::class)],
            'checks.*.page' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'checks.*.section' => ['nullable', 'string', 'max:120'],
            'user_advice' => ['nullable', 'array', 'max:5'],
            'user_advice.*' => ['required', 'string', 'max:255'],
            'priority' => ['nullable', V::enum(Priority::class)],
            'recommendation_level' => ['required', V::in(['technician', 'all'])],
            'notify_technician' => ['boolean'],
            'source' => ['nullable', 'string', 'max:255'],
        ], [
            'code.regex' => 'Format attendu : R-HEM-004 (diagnostic), A-06 (alerte) ou P-05 (priorité).',
            'conditions.required' => 'Une règle doit avoir au moins une condition (SI …).',
        ], ['title' => 'intitulé', 'conditions' => 'conditions']);

        $type = $creating ? RuleType::from($data['type']) : $rule->type;
        if ($type === RuleType::Priority && empty($data['priority'])) {
            throw ValidationException::withMessages(['priority' => 'Indiquez la priorité proposée (ALORS).']);
        }

        $actions = match ($type) {
            RuleType::Diagnostic => ['checks' => array_values($data['checks'] ?? []), 'user_advice' => array_values($data['user_advice'] ?? [])],
            RuleType::Priority => ['priority' => $data['priority']],
            RuleType::Alert => $rule?->actions ?? [],
        };

        $conditions = array_map(fn ($c) => ['field' => $c['field'], 'operator' => $c['operator'], 'value' => $c['value'] ?? null], $data['conditions']);

        return array_filter([
            'code' => $data['code'] ?? null,
            'type' => $data['type'] ?? null,
        ]) + [
            'category_id' => $data['category_id'] ?? null,
            'title' => $data['title'],
            'summary' => collect($conditions)->map(fn ($c) => mb_strtolower($this->evaluator->valueLabel($c['field'], $c['value']) ?: $this->evaluator->fieldLabel($c['field'])))->implode(' · '),
            'conditions' => $conditions,
            'actions' => $actions,
            'recommendation_level' => $data['recommendation_level'],
            'notify_technician' => $data['notify_technician'] ?? true,
            'source' => $data['source'] ?? null,
        ];
    }

    private function snapshot(Rule $rule, string $note, Request $request): void
    {
        $rule->versions()->create([
            'version' => $rule->version,
            'status' => $rule->status->value,
            'snapshot' => $rule->snapshot(),
            'change_note' => $note,
            'user_id' => $request->user()->id,
        ]);
    }

    private function listItem(Rule $r): array
    {
        return [
            'id' => $r->id, 'code' => $r->code, 'title' => $r->title, 'summary' => $r->summary,
            'status' => $r->status->toArray(), 'version' => $r->version,
            'category' => $r->category?->name,
        ];
    }

    private function detail(Rule $r): array
    {
        return [
            ...$this->listItem($r),
            'type' => $r->type->value,
            'category_id' => $r->category_id,
            'conditions' => collect($r->conditions)->map(fn ($c) => [
                ...$c,
                'field_label' => $this->evaluator->fieldLabel($c['field']),
                'operator_label' => ConditionEvaluator::OPERATORS[$c['operator']] ?? $c['operator'],
                'value_label' => $this->evaluator->valueLabel($c['field'], $c['value'] ?? null),
            ]),
            'checks' => $r->actions['checks'] ?? [],
            'user_advice' => $r->actions['user_advice'] ?? [],
            'priority' => $r->actions['priority'] ?? null,
            'alert' => $r->type === RuleType::Alert ? $r->actions : null,
            'recommendation_level' => $r->recommendation_level,
            'notify_technician' => $r->notify_technician,
            'source' => $r->source,
            'uses' => $r->hypotheses_count,
            'validated_by' => $r->validator?->name,
            'validated_at' => Present::date($r->validated_at),
            'versions' => $r->versions->map(fn ($v) => [
                'version' => $v->version, 'status' => $v->status, 'note' => $v->change_note,
                'user' => $v->user?->name, 'date' => Present::date($v->created_at),
            ]),
            'editable' => $r->type !== RuleType::Alert,
        ];
    }

    private function editorOptions(): array
    {
        $questions = DiagnosticQuestion::query()->orderBy('position')->get();

        return [
            'categories' => EquipmentCategory::query()->orderBy('name')->get(['id', 'name', 'code']),
            'statuses' => RuleStatus::options(),
            'operators' => collect(ConditionEvaluator::OPERATORS)->map(fn ($label, $value) => compact('value', 'label'))->values(),
            'documentTypes' => DocumentType::options(),
            'priorities' => Priority::options(),
            'fields' => [
                ['value' => 'symptom', 'label' => 'Symptôme', 'operators' => ['has'], 'options' => Symptom::options()],
                ...$questions->map(fn ($q) => [
                    'value' => 'answer.'.$q->key, 'label' => 'Réponse · '.mb_strtolower($q->label), 'operators' => ['eq', 'neq'], 'options' => $q->options,
                ])->all(),
                ['value' => 'impact', 'label' => 'Impact', 'operators' => ['eq', 'neq'], 'options' => Impact::options()],
                ['value' => 'criticality', 'label' => 'Criticité de l’équipement', 'operators' => ['eq', 'neq'], 'options' => Criticality::options()],
                ['value' => 'type', 'label' => 'Type de demande', 'operators' => ['eq'], 'options' => [['value' => 'report', 'label' => 'Signalement'], ['value' => 'question', 'label' => 'Question']]],
                ['value' => 'error_code', 'label' => 'Code d’erreur', 'operators' => ['filled', 'eq'], 'options' => null],
                ['value' => 'history.part_replaced_days', 'label' => 'Historique · jours depuis un remplacement de pièce', 'operators' => ['lte'], 'options' => null],
                ['value' => 'history.reports_60d', 'label' => 'Historique · signalements sur 60 jours', 'operators' => ['gte'], 'options' => null],
            ],
        ];
    }
}
