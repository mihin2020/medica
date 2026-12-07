<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Equipment;
use App\Models\Organization;
use App\Models\PreventivePlan;
use App\Models\Rule;
use App\Models\Setting;
use App\Support\Present;
use App\Support\XlsxExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule as ValidationRule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PreventiveController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        [$base, $filters, $month] = $this->scope($request);

        $plans = $this->tableQuery($base, $filters)->with('equipment.organization')
            ->paginate(10)->withQueryString()
            ->through(fn ($p) => [
                ...Present::plan($p),
                'equipment' => ['code' => $p->equipment->code, 'name' => $p->equipment->name, 'organization' => $p->equipment->organization->short_name],
            ]);

        $calendar = (clone $base)->with('equipment')
            ->whereBetween('next_due_at', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()])
            ->orderBy('next_due_at')->get()
            ->groupBy(fn ($p) => $p->next_due_at->day)
            ->map(fn ($g) => $g->map(fn ($p) => ['code' => $p->equipment->code, 'name' => $p->equipment->name, 'state' => $p->dueState(), 'id' => $p->id])->values());

        $overdue = (clone $base)->whereDate('next_due_at', '<', Carbon::today())->with('equipment.organization')->orderBy('next_due_at')->get();

        return Inertia::render('Preventive/Index', [
            'plans' => $plans,
            'overdue' => $overdue->map(fn ($p) => [
                'equipment' => $p->equipment->name.' '.$p->equipment->code.' ('.$p->equipment->organization->short_name.')',
                'date' => $p->next_due_at->format('d/m/Y'),
            ]),
            'calendar' => [
                'month' => $month->format('Y-m'),
                'label' => ucfirst($month->locale('fr')->isoFormat('MMMM YYYY')),
                'first_weekday' => $month->copy()->startOfMonth()->dayOfWeekIso, // 1 = lundi
                'days' => $month->daysInMonth,
                'today' => now()->format('Y-m') === $month->format('Y-m') ? now()->day : null,
                'current' => now()->format('Y-m'),
                'prev' => $month->copy()->subMonth()->format('Y-m'),
                'next' => $month->copy()->addMonth()->format('Y-m'),
                // Objet JSON garanti (jamais un tableau vide) : clé = jour du mois.
                'events' => (object) $calendar->all(),
            ],
            'alerts' => [
                'before_days' => (int) Setting::get('alert_days_before', 15),
                'on_due_day' => (bool) Setting::get('alert_on_due_day', true),
                'daily_overdue' => (bool) Setting::get('alert_daily_overdue', true),
            ],
            'filters' => $filters + ['month' => $month->format('Y-m')],
            'organizations' => $user->isScopedToOrganization() ? [] : Organization::query()->orderBy('short_name')->get()->map(fn ($o) => Present::organization($o)),
            'equipmentOptions' => $user->can('preventive.manage')
                ? Equipment::query()->with('organization')->orderBy('name')->get()->map(fn ($e) => ['id' => $e->id, 'label' => "{$e->name} · {$e->code} · {$e->organization->short_name}"])
                : [],
            'periodicities' => collect(PreventivePlan::PERIODICITIES)->map(fn ($label, $value) => compact('value', 'label'))->values(),
            'canRecord' => $user->can('diagnosis.validate'),
        ]);
    }

    /** Export Excel des échéances affichées (mêmes filtres que le tableau). */
    public function export(Request $request): StreamedResponse
    {
        [$base, $filters] = $this->scope($request);
        $rows = $this->tableQuery($base, $filters)->with('equipment.organization')->lazy();

        return XlsxExport::download('echeances-preventives', 'Échéances préventives', [
            'Identifiant' => 12, 'Équipement' => 30, 'Établissement' => 26, 'Ville' => 16, 'Opération' => 40,
            'Périodicité' => 14, 'Dernière réalisation' => 18, 'Échéance' => 14, 'État' => 14, 'Référence' => 28,
        ], $rows->map(fn (PreventivePlan $p) => [
            $p->equipment->code, $p->equipment->name, $p->equipment->organization->name, $p->equipment->organization->city,
            $p->operation, PreventivePlan::PERIODICITIES[$p->periodicity_months] ?? $p->periodicity_months.' mois',
            $p->last_done_at?->format('d/m/Y'), $p->next_due_at->format('d/m/Y'), Present::plan($p)['state_label'], $p->reference,
        ]));
    }

    /** @return array{0: Builder, 1: array, 2: Carbon} */
    private function scope(Request $request): array
    {
        $user = $request->user();
        $range = in_array($request->query('range'), ['30', '90', 'all'], true) ? $request->query('range') : '30';
        $orgId = Str::isUuid($request->query('organization')) ? $request->query('organization') : null;
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? Carbon::parse($request->query('month').'-01') : now()->startOfMonth();
        $day = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('day')) ? $request->query('day') : null;

        $base = PreventivePlan::query()->where('is_active', true)
            ->whereHas('equipment', fn ($e) => $e->visibleTo($user)->when($orgId, fn ($q) => $q->where('organization_id', $orgId)));

        return [$base, ['range' => $range, 'organization' => $orgId, 'day' => $day], $month];
    }

    private function tableQuery($base, array $filters)
    {
        return (clone $base)
            ->when($filters['day'], fn ($q, $d) => $q->whereDate('next_due_at', $d))
            ->when(! $filters['day'] && $filters['range'] !== 'all', fn ($q) => $q->where(fn ($w) => $w->whereDate('next_due_at', '<', Carbon::today())
                ->orWhereBetween('next_due_at', [Carbon::today(), Carbon::today()->addDays((int) $filters['range'])])))
            ->orderBy('next_due_at')->orderBy('id');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $plan = PreventivePlan::create($data + ['is_active' => true]);
        AuditLog::record('preventive.created', "Plan préventif « {$plan->operation} » créé", $plan);

        return back()->with('success', 'Plan préventif ajouté.');
    }

    public function update(Request $request, PreventivePlan $plan): RedirectResponse
    {
        $data = $this->validated($request, true);
        $plan->update($data);
        AuditLog::record('preventive.updated', "Plan préventif « {$plan->operation} » modifié", $plan);

        return back()->with('success', 'Plan préventif mis à jour.');
    }

    /** Règles d'alerte (A-01 à A-03) : jours avant échéance, jour J, rappel quotidien. */
    public function alerts(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'before_days' => ['required', 'integer', 'min:1', 'max:90'],
            'on_due_day' => ['boolean'],
            'daily_overdue' => ['boolean'],
        ]);

        Setting::put('alert_days_before', $data['before_days']);
        Setting::put('alert_on_due_day', $data['on_due_day'] ?? false);
        Setting::put('alert_daily_overdue', $data['daily_overdue'] ?? false);
        Rule::query()->where('code', 'A-01')->update(['title' => "Alerte {$data['before_days']} jours avant l’échéance", 'actions' => json_encode(['event' => 'preventive_before', 'days' => $data['before_days']])]);
        AuditLog::record('settings.alerts', 'Règles d’alerte préventive modifiées', null, $data);

        return back()->with('success', 'Règles d’alerte enregistrées.');
    }

    private function validated(Request $request, bool $update = false): array
    {
        return $request->validate([
            'equipment_id' => [$update ? 'sometimes' : 'required', 'uuid', 'exists:equipment,id'],
            'operation' => ['required', 'string', 'max:255'],
            'periodicity_months' => ['required', 'integer', ValidationRule::in(array_keys(PreventivePlan::PERIODICITIES))],
            'last_done_at' => ['nullable', 'date', 'before_or_equal:today'],
            'next_due_at' => ['required', 'date'],
            'reference' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ], [], ['operation' => 'opération', 'periodicity_months' => 'périodicité', 'next_due_at' => 'prochaine échéance', 'last_done_at' => 'dernière réalisation']);
    }
}
