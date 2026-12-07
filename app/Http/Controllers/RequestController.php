<?php

namespace App\Http\Controllers;

use App\Enums\CheckResult;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\RequestStatus;
use App\Enums\Role;
use App\Enums\Symptom;
use App\Http\Requests\ReportRequest;
use App\Models\Analysis;
use App\Models\Equipment;
use App\Models\MaintenanceRequest;
use App\Models\Organization;
use App\Models\RequestAttachment;
use App\Models\User;
use App\Services\Expert\ExpertSystem;
use App\Services\RequestWorkflow;
use App\Support\Present;
use App\Support\XlsxExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RequestController extends Controller
{
    public function __construct(private readonly RequestWorkflow $workflow) {}

    /** @return array{0: Builder, 1: Builder, 2: string} requête filtrée, base (sans filtre d'onglet), onglet */
    private function listQuery(Request $request): array
    {
        $user = $request->user();
        $tab = $request->query('tab', $user->can('requests.manage') ? 'todo' : 'all');
        $base = MaintenanceRequest::query()->visibleTo($user)
            ->when($request->query('organization'), fn ($q, $o) => $q->where('organization_id', $o));

        $query = (clone $base)
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('search'), fn ($q, $s) => $q->where(fn ($q) => $q->where('number', 'like', "%{$s}%")
                ->orWhere('summary', 'like', "%{$s}%")
                ->orWhereHas('equipment', fn ($e) => $e->where('name', 'like', "%{$s}%")->orWhere('code', 'like', "%{$s}%"))));

        match ($tab) {
            'todo' => $query->open(),
            'mine' => $query->open()->where('assigned_to', $user->id),
            'resolved' => $query->where('status', RequestStatus::Resolved),
            'own' => $query->where('reporter_id', $user->id),
            default => null,
        };

        return [$query, $base, $tab];
    }

    /** Export Excel de la liste affichée (mêmes onglet et filtres). */
    public function export(Request $request): StreamedResponse
    {
        [$query, , $tab] = $this->listQuery($request);
        $rows = $query->with(['equipment', 'organization', 'reporter', 'assignee'])
            ->when($tab === 'resolved', fn ($q) => $q->latest('resolved_at'), fn ($q) => $q->byPriority())
            ->lazy();

        return XlsxExport::download('demandes', 'Demandes', [
            'N°' => 10, 'Type' => 12, 'Équipement' => 30, 'Identifiant' => 12, 'Établissement' => 26, 'Ville' => 16,
            'Résumé' => 48, 'Priorité' => 11, 'État' => 22, 'Canal' => 10, 'Signalé par' => 22, 'Technicien' => 20,
            'Signalée le' => 17, 'Résolue le' => 17,
        ], $rows->map(fn (MaintenanceRequest $r) => [
            $r->number, $r->type === 'question' ? 'Question' : 'Signalement', $r->equipment?->name, $r->equipment?->code,
            $r->organization->name, $r->organization->city, $r->summary, $r->priority->label(), $r->status->label(),
            $r->channel === 'qr' ? 'QR code' : 'Plateforme', $r->reporter_display_name, $r->assignee?->name,
            $r->created_at?->format('d/m/Y H:i'), $r->resolved_at?->format('d/m/Y H:i'),
        ]));
    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        $staff = $user->can('requests.manage');
        [$query, $base, $tab] = $this->listQuery($request);

        $requests = $query->with(['equipment.organization', 'organization', 'latestAnalysis', 'assignee'])
            ->when($tab === 'resolved', fn ($q) => $q->latest('resolved_at'), fn ($q) => $q->byPriority())
            ->paginate(20)->withQueryString()
            ->through(fn ($r) => Present::requestRow($r));

        $counts = collect(RequestStatus::open())->map(fn (RequestStatus $s) => [
            ...$s->toArray(),
            'count' => (clone $base)->where('status', $s)->count(),
        ])->push([
            ...RequestStatus::Resolved->toArray(),
            'label' => 'Résolue (30 j)',
            'count' => (clone $base)->where('status', RequestStatus::Resolved)->where('resolved_at', '>=', now()->subDays(30))->count(),
        ]);

        return Inertia::render('Requests/Index', [
            'requests' => $requests,
            'counts' => $counts,
            'tabs' => array_values(array_filter([
                $staff ? ['value' => 'todo', 'label' => 'À traiter', 'count' => (clone $base)->open()->count()] : null,
                $user->role === Role::Technician ? ['value' => 'mine', 'label' => 'Mes interventions', 'count' => (clone $base)->open()->where('assigned_to', $user->id)->count()] : null,
                ! $staff ? ['value' => 'own', 'label' => 'Mes demandes', 'count' => (clone $base)->where('reporter_id', $user->id)->count()] : null,
                ['value' => 'resolved', 'label' => 'Résolues', 'count' => null],
                ['value' => 'all', 'label' => 'Toutes', 'count' => null],
            ])),
            'filters' => ['tab' => $tab, ...$request->only(['organization', 'status', 'search'])],
            'organizations' => $user->isScopedToOrganization() ? [] : Organization::query()->orderBy('short_name')->get()->map(fn ($o) => Present::organization($o)),
            'statuses' => RequestStatus::options(),
        ]);
    }

    public function create(Request $request): Response
    {
        $user = $request->user();
        $selected = $request->query('equipement')
            ? Equipment::query()->visibleTo($user)->where('code', $request->query('equipement'))->with(['organization', 'category'])->first()
            : null;

        return Inertia::render('Requests/Create', [
            'equipmentOptions' => Equipment::query()->visibleTo($user)->with('organization')->orderBy('name')->get()
                ->map(fn ($e) => [
                    'id' => $e->id, 'code' => $e->code, 'name' => $e->name, 'service' => $e->service,
                    'organization' => $e->organization->display_name, 'organization_id' => $e->organization_id,
                ]),
            'selected' => $selected?->id,
            'symptoms' => Symptom::options(),
            'impacts' => array_map(fn (Impact $i) => $i->toArray(), Impact::cases()),
            'type' => $request->query('type') === 'question' ? 'question' : 'report',
        ]);
    }

    /** Questions complémentaires selon l'équipement et les symptômes (étape 3). */
    public function questions(Request $request, ExpertSystem $expert): JsonResponse
    {
        $data = $request->validate([
            'equipment_id' => ['required', 'uuid'],
            'symptoms' => ['array'],
            'symptoms.*' => ['string'],
        ]);
        $equipment = Equipment::query()->visibleTo($request->user())->findOrFail($data['equipment_id']);

        return response()->json([
            'questions' => $expert->questionsFor($equipment, $data['symptoms'] ?? [])
                ->map(fn ($q) => $q->only(['key', 'label', 'options', 'help'])),
        ]);
    }

    public function store(ReportRequest $request): RedirectResponse
    {
        $user = $request->user();
        $equipment = Equipment::query()->visibleTo($user)->findOrFail($request->validated('equipment_id'));

        $created = $this->workflow->create(
            $request->validated(), $equipment, $equipment->organization, $user, 'web', $request->file('files', []),
        );

        return redirect()->route('requests.show', $created)
            ->with('success', "Votre demande {$created->number} a bien été envoyée. Le technicien est informé.");
    }

    public function show(Request $request, MaintenanceRequest $maintenanceRequest): Response
    {
        $user = $request->user();
        $r = $maintenanceRequest;
        abort_if($user->isScopedToOrganization() && $r->organization_id !== $user->organization_id, 404);

        $r->load([
            'equipment.organization', 'equipment.category', 'organization', 'reporter', 'assignee', 'priorityRule',
            'answers.question', 'attachments', 'events.user', 'messages.user', 'interventions.technician',
            'latestAnalysis.hypotheses.checks', 'latestAnalysis.hypotheses.rule', 'latestAnalysis.decidedBy',
        ]);

        $data = [
            'request' => [
                ...Present::requestRow($r),
                'description' => $r->description,
                'symptoms' => collect($r->symptoms ?? [])->map(fn ($s) => Symptom::labelFor($s))->values(),
                'error_code' => $r->error_code,
                'occurred_at' => Present::dateTime($r->occurred_at),
                'circumstances' => $r->circumstances,
                'impact' => $r->impact?->toArray(),
                'channel' => $r->channel,
                'reporter' => $r->reporter_display_name,
                'reporter_phone' => $user->can('requests.manage') ? $r->reporter_phone : null,
                'created_at_full' => Present::human($r->created_at),
                'resolved_at' => Present::human($r->resolved_at),
                'priority_rule' => $r->priorityRule ? ['code' => $r->priorityRule->code, 'title' => $r->priorityRule->title] : null,
                'priority_overridden' => $r->priority_overridden,
                'answers' => $r->answers->map(fn ($a) => ['question' => $a->question->label, 'answer' => $a->question->optionLabel($a->value)]),
                'attachments' => $r->attachments->map(fn (RequestAttachment $a) => [
                    'id' => $a->id, 'name' => $a->original_name,
                    'url' => route('requests.attachment', [$r, $a]),
                    'is_image' => str_starts_with((string) $a->mime_type, 'image/'),
                ]),
                'allowed_statuses' => collect($r->status->allowedTransitions())->map->toArray()->values(),
                'is_open' => $r->status->isOpen(),
            ],
            'timeline' => $this->timeline($r),
            'messages' => $r->messages->map(fn ($m) => [
                'author' => $m->user?->name ?? $m->author_name ?? $r->reporter_display_name,
                'initials' => $m->user?->initials() ?? mb_strtoupper(mb_substr($m->author_name ?? $r->reporter_display_name, 0, 2)),
                'is_staff' => (bool) $m->user && $m->user->role !== Role::User,
                'body' => $m->body,
                'when' => $m->created_at->isToday() ? $m->created_at->format('H:i') : Present::human($m->created_at),
            ]),
            'analysis' => $this->analysisPayload($r->latestAnalysis),
            'interventions' => $r->interventions->map(fn ($i) => [
                'date' => Present::date($i->performed_at), 'technician' => $i->technician->name,
                'result' => $i->result->toArray(), 'operations' => $i->operations,
            ]),
            'userAdvice' => $this->userAdvice($r),
        ];

        if ($user->can('requests.manage')) {
            $data['technicians'] = User::query()->technicians()->orderBy('name')->get(['id', 'name']);
            $data['priorities'] = Priority::options();
        }

        return Inertia::render('Requests/Show', $data);
    }

    public function attachment(Request $request, MaintenanceRequest $maintenanceRequest, RequestAttachment $attachment): StreamedResponse
    {
        $user = $request->user();
        abort_if($attachment->maintenance_request_id !== $maintenanceRequest->id, 404);
        abort_if($user->isScopedToOrganization() && $maintenanceRequest->organization_id !== $user->organization_id, 404);

        return Storage::disk('local')->response($attachment->path, $attachment->original_name);
    }

    public function message(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        $user = $request->user();
        abort_if($user->isScopedToOrganization() && $maintenanceRequest->organization_id !== $user->organization_id, 404);
        abort_unless($maintenanceRequest->status->isOpen(), 422, 'Cette demande est clôturée.');
        $data = $request->validate(['body' => ['required', 'string', 'min:2', 'max:2000']], [], ['body' => 'message']);

        $this->workflow->addMessage($maintenanceRequest, $data['body'], $user);

        return back()->with('success', 'Message envoyé.');
    }

    public function status(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::enum(RequestStatus::class)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $target = RequestStatus::from($data['status']);

        $target === RequestStatus::Resolved
            ? $this->workflow->resolve($maintenanceRequest, $request->user())
            : $this->workflow->changeStatus($maintenanceRequest, $target, $request->user(), note: $data['note'] ?? null);

        return back()->with('success', "Statut mis à jour : {$target->label()}.");
    }

    public function priority(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        $data = $request->validate([
            'priority' => ['required', Rule::enum(Priority::class)],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ], [], ['reason' => 'motif']);
        $this->workflow->changePriority($maintenanceRequest, Priority::from($data['priority']), $request->user(), $data['reason']);

        return back()->with('success', 'Priorité modifiée (modification tracée).');
    }

    public function assign(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        $data = $request->validate(['technician_id' => ['nullable', Rule::exists('users', 'id')->where('role', Role::Technician->value)->where('is_active', true)]]);
        $technician = $data['technician_id'] ? User::query()->find($data['technician_id']) : null;
        $this->workflow->assign($maintenanceRequest, $technician, $request->user());

        return back()->with('success', $technician ? "Demande transmise à {$technician->name}." : 'Technicien retiré.');
    }

    /** Relance l'analyse (ex. après de nouvelles réponses ou une nouvelle règle validée). */
    public function reanalyse(MaintenanceRequest $maintenanceRequest, ExpertSystem $expert): RedirectResponse
    {
        abort_unless($maintenanceRequest->equipment_id && $maintenanceRequest->type === 'report', 422);
        $analysis = $expert->analyse($maintenanceRequest);
        $maintenanceRequest->events()->create([
            'user_id' => auth()->id(), 'type' => 'analysis',
            'note' => 'Nouvelle analyse : '.($analysis->is_covered ? $analysis->rules_applicable.' hypothèse(s)' : 'cas non couvert'),
        ]);

        return back()->with('success', 'Analyse relancée avec la base de règles v'.$analysis->ruleset_version.'.');
    }

    private function analysisPayload(?Analysis $a): ?array
    {
        if (! $a) {
            return null;
        }

        return [
            'id' => $a->id,
            'is_covered' => $a->is_covered,
            'ruleset_version' => $a->ruleset_version,
            'rules_evaluated' => $a->rules_evaluated,
            'rules_applicable' => $a->rules_applicable,
            'created_at' => $a->created_at->format('d/m/Y \à H:i'),
            'history_notes' => $a->history_notes ?? [],
            'sources' => collect($a->sources ?? [])->map(fn ($s) => [
                ...$s,
                'url' => ! empty($s['document_id']) ? route('documents.show', ['document' => $s['document_id'], 'page' => $s['page'] ?? null]) : null,
            ]),
            'hypotheses' => $a->hypotheses->map(fn ($h) => [
                'id' => $h->id,
                'rank' => $h->rank,
                'title' => $h->title,
                'rule_code' => $h->rule_code,
                'rule_version' => $h->rule_version,
                'rule_status' => $h->rule?->status->toArray(),
                'rule_id' => $h->rule_id,
                'satisfied' => $h->satisfied,
                'total' => $h->total,
                'justification' => $h->justification,
                'checks' => $h->checks->map(fn ($c) => [
                    'id' => $c->id, 'label' => $c->label, 'reference' => $c->reference,
                    'result' => $c->result?->value, 'hypothesis_rank' => $h->rank,
                ]),
            ]),
            'check_results' => CheckResult::options(),
            'decision' => $a->decision ? [
                'value' => $a->decision,
                'label' => Analysis::DECISIONS[$a->decision],
                'hypothesis_id' => $a->decision_hypothesis_id,
                'other_cause' => $a->decision_other_cause,
                'comment' => $a->decision_comment,
                'by' => $a->decidedBy?->name,
                'at' => Present::human($a->decided_at),
            ] : null,
            'decisions' => collect(Analysis::DECISIONS)->map(fn ($label, $value) => compact('value', 'label'))->values(),
        ];
    }

    /** Étapes du suivi affichées à la personne qui a signalé. */
    private function timeline(MaintenanceRequest $r): array
    {
        return self::trackingSteps($r);
    }

    public static function trackingSteps(MaintenanceRequest $r): array
    {
        $events = $r->events;
        $at = function (string $status) use ($events) {
            $e = $events->first(fn ($e) => $e->type === 'status' && $e->to_value === $status);

            return $e?->created_at;
        };
        $analysisEvent = $events->first(fn ($e) => $e->type === 'analysis');
        $assigned = $events->first(fn ($e) => $e->type === 'status' && $e->to_value === RequestStatus::Assigned->value);
        $order = ['new' => 0, 'analysing' => 1, 'awaiting_info' => 2, 'assigned' => 2, 'in_progress' => 3, 'resolved' => 4, 'cancelled' => 4];
        $current = $order[$r->status->value];
        $time = fn ($d) => $d ? ($d->isToday() ? $d->format('H:i') : $d->format('d/m H:i')) : null;

        $steps = [
            ['label' => 'Demande envoyée', 'at' => $time($r->created_at), 'done' => true, 'note' => null],
        ];
        if ($r->type === 'report' && $r->equipment_id) {
            $steps[] = ['label' => 'Analysée par le système', 'at' => $time($analysisEvent?->created_at), 'done' => (bool) $analysisEvent, 'note' => null];
        }
        $steps[] = ['label' => 'Transmise au technicien', 'at' => $time($assigned?->created_at), 'done' => $current >= 2,
            'note' => $assigned?->note ?? ($r->assignee ? $r->assignee->name.' informé' : null)];
        if ($r->status === RequestStatus::AwaitingInfo) {
            $steps[] = ['label' => 'Information demandée', 'at' => $time($at('awaiting_info')), 'done' => true, 'note' => 'Répondez au technicien ci-dessous', 'current' => true];
        }
        $steps[] = ['label' => 'En intervention', 'at' => $time($at('in_progress')), 'done' => $current >= 3, 'note' => null];
        $steps[] = ['label' => $r->status === RequestStatus::Cancelled ? 'Annulée' : 'Résolue', 'at' => $time($r->resolved_at ?? $at('cancelled')), 'done' => $current >= 4, 'note' => null];

        return $steps;
    }

    /** Recommandations sans risque destinées à l'utilisateur (règles « utilisateur et technicien »). */
    private function userAdvice(MaintenanceRequest $r): array
    {
        return self::adviceFor($r);
    }

    public static function adviceFor(MaintenanceRequest $r): array
    {
        $advice = collect();
        foreach ($r->latestAnalysis?->hypotheses ?? [] as $h) {
            if ($h->rule && $h->rule->recommendation_level === 'all') {
                $advice = $advice->merge($h->rule->actions['user_advice'] ?? []);
            }
        }
        if ($r->impact === Impact::FullStop) {
            $advice->push('Laissez l’appareil débranché.');
            $advice->push('Orientez les échantillons urgents selon la procédure du laboratoire.');
        }
        $advice->push('N’ouvrez pas l’appareil.');

        return $advice->unique()->values()->all();
    }
}
