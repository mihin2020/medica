<?php

namespace App\Http\Controllers;

use App\Enums\Criticality;
use App\Enums\DocumentType;
use App\Enums\EquipmentStatus;
use App\Enums\RuleType;
use App\Http\Requests\EquipmentRequest;
use App\Models\Analysis;
use App\Models\AuditLog;
use App\Models\Equipment;
use App\Models\EquipmentCategory;
use App\Models\Organization;
use App\Models\Rule;
use App\Support\Present;
use App\Support\XlsxExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EquipmentController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->only(['search', 'category', 'organization', 'status']);
        $user = $request->user();

        $equipment = $this->filtered($request)
            ->with(['category', 'organization', 'nextPreventivePlan'])
            ->withCount(['requests', 'interventions'])
            ->orderByRaw("FIELD(status, 'down', 'degraded', 'in_service', 'out_of_service')")
            ->orderBy('code')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Equipment $e) => [
                ...Present::equipmentSummary($e),
                'next_due' => $e->nextPreventivePlan ? Present::plan($e->nextPreventivePlan) : null,
                'deletable' => $e->requests_count === 0 && $e->interventions_count === 0,
            ]);

        return Inertia::render('Equipment/Index', [
            'equipment' => $equipment,
            'filters' => $filters,
            'total' => Equipment::query()->visibleTo($user)->count(),
            'organizationsCount' => Equipment::query()->visibleTo($user)->distinct('organization_id')->count('organization_id'),
            'categories' => EquipmentCategory::query()->orderBy('name')->get(['id', 'name']),
            'organizations' => $user->isScopedToOrganization() ? [] : Organization::query()->orderBy('short_name')->get()->map(fn ($o) => Present::organization($o)),
            'statuses' => EquipmentStatus::options(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $rows = $this->filtered($request)->with(['category', 'organization', 'nextPreventivePlan'])->orderBy('code')->lazy();

        return XlsxExport::download('parc-equipements', 'Parc des équipements', [
            'Identifiant' => 12, 'Équipement' => 32, 'Catégorie' => 18, 'Établissement' => 28, 'Ville' => 16, 'Service' => 18,
            'Localisation' => 18, 'Fabricant' => 18, 'Modèle' => 18, 'N° de série' => 18, 'Mise en service' => 15,
            'Fin de garantie' => 15, 'Criticité' => 12, 'État' => 14, 'Prochaine échéance préventive' => 18,
        ], $rows->map(fn (Equipment $e) => [
            $e->code, $e->name, $e->category->name, $e->organization->name, $e->organization->city, $e->service,
            $e->location, $e->manufacturer, $e->model, $e->serial_number, $e->installed_at?->format('d/m/Y'),
            $e->warranty_ends_at?->format('d/m/Y'), $e->criticality->label(), $e->status->label(),
            $e->nextPreventivePlan?->next_due_at?->format('d/m/Y'),
        ]));
    }

    public function show(Request $request, Equipment $equipment): Response
    {
        $this->authorizeVisible($request, $equipment);
        $equipment->load([
            'category', 'organization', 'documents',
            'preventivePlans' => fn ($q) => $q->where('is_active', true)->orderBy('next_due_at'),
            'requests' => fn ($q) => $q->with(['reporter', 'latestAnalysis', 'messages.user'])->latest(),
            'interventions' => fn ($q) => $q->with(['technician', 'parts'])->latest('performed_at'),
        ]);

        $rules = Rule::query()->ofType(RuleType::Diagnostic)
            ->where(fn ($q) => $q->whereNull('category_id')->orWhere('category_id', $equipment->category_id))
            ->withCount('hypotheses')->orderBy('code')->get();

        return Inertia::render('Equipment/Show', [
            'equipment' => [
                ...Present::equipmentSummary($equipment),
                'location' => $equipment->location,
                'manufacturer' => $equipment->manufacturer,
                'model' => $equipment->model,
                'serial_number' => $equipment->serial_number,
                'acquired_at' => Present::date($equipment->acquired_at),
                'installed_at' => Present::date($equipment->installed_at),
                'supplier' => $equipment->supplier,
                'warranty_ends_at' => Present::date($equipment->warranty_ends_at),
                'warranty_active' => $equipment->warranty_ends_at?->isFuture(),
                'maintenance_contract' => $equipment->maintenance_contract,
                'criticality_note' => $equipment->criticality_note,
                'qr_url' => route('public.equipment', $equipment->qr_token),
            ],
            'documents' => $equipment->documents->sortBy(fn ($d) => $d->type->value)->values()->map(fn ($d) => [
                'id' => $d->id, 'title' => $d->title, 'type' => $d->type->toArray(), 'version' => $d->version,
                'pages' => $d->pages, 'note' => $d->note, 'has_file' => (bool) $d->file_path,
                'format' => $d->mime_type === 'application/pdf' || ! $d->file_path ? 'PDF' : strtoupper(pathinfo($d->file_path, PATHINFO_EXTENSION)),
            ]),
            'history' => $this->history($equipment),
            'interactions' => $equipment->requests->filter(fn ($r) => $r->messages->isNotEmpty() || $r->type === 'question')->values()->map(fn ($r) => [
                'number' => $r->number, 'summary' => $r->summary, 'type' => $r->type,
                'status' => $r->status->toArray(), 'created_at' => Present::human($r->created_at),
                'messages' => $r->messages->map(fn ($m) => [
                    'author' => $m->user?->name ?? $m->author_name ?? $r->reporter_display_name,
                    'body' => $m->body, 'when' => Present::human($m->created_at),
                ]),
            ]),
            'rules' => $rules->map(fn (Rule $r) => [
                'id' => $r->id, 'code' => $r->code, 'title' => $r->title, 'summary' => $r->summary,
                'version' => $r->version, 'status' => $r->status->toArray(), 'uses' => $r->hypotheses_count,
            ]),
            'plans' => $equipment->preventivePlans->map(fn ($p) => Present::plan($p)),
            'documentTypes' => DocumentType::options(),
            'openRequest' => $equipment->requests->first(fn ($r) => $r->status->isOpen())?->number,
            'deletable' => $equipment->requests->isEmpty() && $equipment->interventions->isEmpty(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Equipment/Form', $this->formOptions() + [
            'equipment' => null,
            'suggestedCode' => Equipment::nextCode(),
        ]);
    }

    public function store(EquipmentRequest $request): RedirectResponse
    {
        $equipment = Equipment::create($request->validated());
        AuditLog::record('equipment.created', "Équipement {$equipment->code} créé", $equipment);

        return redirect()->route('equipment.show', $equipment)->with('success', 'Équipement ajouté au parc. Son QR code est prêt à imprimer.');
    }

    public function edit(Equipment $equipment): Response
    {
        return Inertia::render('Equipment/Form', $this->formOptions() + [
            'equipment' => [
                ...$equipment->only(['id', 'code', 'name', 'category_id', 'organization_id', 'service', 'location', 'manufacturer',
                    'model', 'serial_number', 'supplier', 'maintenance_contract', 'criticality_note']),
                'criticality' => $equipment->criticality->value,
                'status' => $equipment->status->value,
                'acquired_at' => $equipment->acquired_at?->toDateString(),
                'installed_at' => $equipment->installed_at?->toDateString(),
                'warranty_ends_at' => $equipment->warranty_ends_at?->toDateString(),
            ],
        ]);
    }

    public function update(EquipmentRequest $request, Equipment $equipment): RedirectResponse
    {
        $equipment->fill($request->validated());
        $changes = array_keys($equipment->getDirty());
        $equipment->save();
        AuditLog::record('equipment.updated', "Équipement {$equipment->code} modifié", $equipment, ['fields' => $changes]);

        return redirect()->route('equipment.show', $equipment)->with('success', 'Fiche de l’équipement enregistrée.');
    }

    /**
     * Suppression réservée aux fiches sans historique (saisie erronée, doublon).
     * Un équipement qui a des demandes ou des interventions se met « Hors service » :
     * son historique de maintenance doit être conservé.
     */
    public function destroy(Equipment $equipment): RedirectResponse
    {
        if ($equipment->requests()->exists() || $equipment->interventions()->exists()) {
            return back()->with('error', "{$equipment->code} a un historique de demandes ou d’interventions : il ne peut pas être supprimé. Passez son état à « Hors service » pour le retirer du parc actif.");
        }

        foreach ($equipment->documents as $document) {
            if ($document->file_path) {
                Storage::disk('local')->delete($document->file_path);
            }
        }
        AuditLog::record('equipment.deleted', "Équipement {$equipment->code} · {$equipment->name} supprimé", null, ['code' => $equipment->code]);
        $equipment->delete();

        return redirect()->route('equipment.index')->with('success', "Équipement {$equipment->code} supprimé.");
    }

    private function filtered(Request $request)
    {
        return Equipment::query()
            ->visibleTo($request->user())
            ->when($request->query('search'), function ($q, $s) {
                $q->where(fn ($q) => $q->where('name', 'like', "%{$s}%")->orWhere('code', 'like', "%{$s}%")
                    ->orWhere('serial_number', 'like', "%{$s}%")->orWhere('model', 'like', "%{$s}%")
                    ->orWhere('manufacturer', 'like', "%{$s}%"));
            })
            ->when($request->query('category'), fn ($q, $c) => $q->where('category_id', $c))
            ->when($request->query('organization'), fn ($q, $o) => $q->where('organization_id', $o))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s));
    }

    private function authorizeVisible(Request $request, Equipment $equipment): void
    {
        $user = $request->user();
        abort_if($user->isScopedToOrganization() && $equipment->organization_id !== $user->organization_id, 404);
    }

    private function formOptions(): array
    {
        return [
            'categories' => EquipmentCategory::query()->orderBy('name')->get(['id', 'name']),
            'organizations' => Organization::query()->active()->orderBy('short_name')->get()->map(fn ($o) => Present::organization($o)),
            'criticalities' => Criticality::options(),
            'statuses' => EquipmentStatus::options(),
        ];
    }

    /** Historique unifié : signalements, analyses, interventions — du plus récent au plus ancien. */
    private function history(Equipment $equipment): Collection
    {
        $items = collect();

        foreach ($equipment->requests as $r) {
            $items->push([
                'at' => $r->created_at, 'kind' => 'request',
                'title' => ($r->type === 'question' ? 'Question' : 'Signalement').' · '.$r->number,
                'meta' => Present::human($r->created_at).' · '.$r->reporter_display_name.' (utilisateur)',
                'body' => $r->description ?: $r->summary, 'url' => route('requests.show', $r),
            ]);
            if ($a = $r->latestAnalysis) {
                $items->push([
                    'at' => $a->created_at, 'kind' => 'analysis', 'title' => 'Analyse du système expert',
                    'meta' => Present::human($a->created_at).' · base de règles v'.$a->ruleset_version,
                    'body' => $a->is_covered
                        ? $a->rules_applicable.' hypothèse'.($a->rules_applicable > 1 ? 's' : '').' proposée'.($a->rules_applicable > 1 ? 's' : '').'. '.($a->decision ? 'Décision du technicien : '.mb_strtolower(Analysis::DECISIONS[$a->decision]).'.' : 'En attente de la décision du technicien.')
                        : 'Aucune hypothèse fiable : analyse par le technicien nécessaire.',
                    'url' => route('requests.show', $r),
                ]);
            }
        }

        foreach ($equipment->interventions as $i) {
            $items->push([
                'at' => $i->performed_at->copy()->setTimeFrom($i->created_at), 'kind' => $i->type,
                'title' => ($i->type === 'preventive' ? 'Maintenance préventive' : 'Intervention corrective').' · '.mb_strtolower($i->result->label()),
                'meta' => Present::date($i->performed_at).' · '.$i->technician->name.' (technicien)',
                'body' => trim($i->operations.($i->parts->isNotEmpty() ? ' Pièces : '.$i->parts->map(fn ($p) => $p->pivot->quantity.' × '.$p->name)->implode(', ').'.' : '')),
                'url' => $i->maintenance_request_id ? route('requests.show', $i->request()->value('number')) : null,
            ]);
        }

        return $items->sortByDesc('at')->values()->map(fn ($i) => collect($i)->except('at')->all());
    }
}
