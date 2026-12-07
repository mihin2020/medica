<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Equipment;
use App\Models\MaintenanceRequest;
use App\Support\Present;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Recherche globale de l'en-tête : équipements, demandes, documents. */
class SearchController extends Controller
{
    public function __invoke(Request $request): Response|\Symfony\Component\HttpFoundation\Response
    {
        $user = $request->user();
        $q = trim((string) $request->query('q', ''));
        $like = '%'.addcslashes($q, '%_\\').'%';

        $equipment = $requests = $documents = collect();
        if (mb_strlen($q) >= 2) {
            $equipment = Equipment::query()->visibleTo($user)->with(['organization', 'category'])
                ->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('code', 'like', $like)
                    ->orWhere('serial_number', 'like', $like)->orWhere('model', 'like', $like))
                ->limit(10)->get()->map(fn ($e) => Present::equipmentSummary($e));

            $requests = MaintenanceRequest::query()->visibleTo($user)->with(['equipment.organization', 'organization'])
                ->where(fn ($w) => $w->where('number', 'like', $like)->orWhere('summary', 'like', $like)->orWhere('description', 'like', $like))
                ->latest()->limit(10)->get()->map(fn ($r) => Present::requestRow($r));

            $documents = Document::query()->with('equipment')
                ->when($user->isScopedToOrganization(), fn ($d) => $d->whereHas('equipment', fn ($e) => $e->where('organization_id', $user->organization_id)))
                ->where('title', 'like', $like)->limit(10)->get()
                ->map(fn ($d) => ['id' => $d->id, 'title' => $d->title, 'type' => $d->type->toArray(), 'equipment' => $d->equipment?->name]);
        }

        // Un seul résultat exact (code scanné ou saisi) : on y va directement.
        if ($equipment->count() === 1 && $requests->isEmpty() && mb_strtoupper($q) === $equipment->first()['code']) {
            return Inertia::location(route('equipment.show', $equipment->first()['code']));
        }

        return Inertia::render('Search', compact('q', 'equipment', 'requests', 'documents'));
    }
}
