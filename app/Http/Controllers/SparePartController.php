<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Equipment;
use App\Models\SparePart;
use App\Services\Notifier;
use App\Support\Present;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SparePartController extends Controller
{
    public function index(): Response
    {
        $parts = SparePart::query()->with(['equipment:id,name', 'movements' => fn ($q) => $q->with('user')->limit(5)])->orderBy('name')->get();

        return Inertia::render('Parts/Index', [
            'parts' => $parts->map(fn (SparePart $p) => [
                'id' => $p->id, 'reference' => $p->reference, 'name' => $p->name,
                'quantity' => $p->quantity, 'min_threshold' => $p->min_threshold, 'state' => $p->stockState(),
                'equipment' => $p->equipment->pluck('name')->unique()->implode(', '),
                'equipment_ids' => $p->equipment->pluck('id'),
                'movements' => $p->movements->map(fn ($m) => [
                    'quantity' => $m->quantity, 'reason' => $m->reason, 'user' => $m->user?->name, 'when' => Present::human($m->created_at),
                ]),
            ]),
            'stats' => [
                'total' => $parts->count(),
                'low' => $parts->filter(fn ($p) => $p->stockState() === 'low')->count(),
                'out' => $parts->filter(fn ($p) => $p->stockState() === 'out')->count(),
                'out_names' => $parts->filter(fn ($p) => $p->stockState() === 'out')->pluck('name')->implode(', '),
            ],
            'equipmentOptions' => Equipment::query()->orderBy('name')->get(['id', 'code', 'name'])
                ->map(fn ($e) => ['id' => $e->id, 'label' => "{$e->name} · {$e->code}"]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $part = DB::transaction(function () use ($data, $request) {
            $part = SparePart::create($data);
            $part->equipment()->sync($data['equipment_ids'] ?? []);
            if ($part->quantity > 0) {
                $part->movements()->create(['quantity' => $part->quantity, 'reason' => 'Stock initial', 'user_id' => $request->user()->id]);
            }

            return $part;
        });
        AuditLog::record('part.created', "Pièce « {$part->name} » ajoutée", $part);

        return back()->with('success', 'Pièce ajoutée.');
    }

    public function update(Request $request, SparePart $part): RedirectResponse
    {
        $data = $this->validated($request, true);
        $part->update(collect($data)->except(['equipment_ids', 'quantity'])->all());
        $part->equipment()->sync($data['equipment_ids'] ?? []);
        AuditLog::record('part.updated', "Pièce « {$part->name} » modifiée", $part);

        return back()->with('success', 'Pièce mise à jour.');
    }

    /** Entrée (réapprovisionnement) ou sortie manuelle, toujours tracée. */
    public function movement(Request $request, SparePart $part, Notifier $notifier): RedirectResponse
    {
        $data = $request->validate([
            'direction' => ['required', 'in:in,out'],
            'quantity' => ['required', 'integer', 'min:1', 'max:9999'],
            'reason' => ['required', 'string', 'max:255'],
        ], [], ['quantity' => 'quantité', 'reason' => 'motif']);

        $qty = $data['direction'] === 'in' ? $data['quantity'] : -$data['quantity'];
        $crossed = false;

        DB::transaction(function () use ($part, $qty, $data, $request, &$crossed) {
            $part = SparePart::query()->lockForUpdate()->findOrFail($part->id);
            if ($part->quantity + $qty < 0) {
                throw ValidationException::withMessages(['quantity' => "Stock insuffisant : {$part->quantity} disponible(s)."]);
            }
            $wasAbove = $part->quantity >= $part->min_threshold;
            $part->increment('quantity', $qty);
            $part->movements()->create(['quantity' => $qty, 'reason' => $data['reason'], 'user_id' => $request->user()->id]);
            $crossed = $wasAbove && $part->fresh()->quantity < $part->min_threshold;
        });

        if ($crossed) {
            $notifier->lowStock($part->fresh());
        }

        return back()->with('success', $qty > 0 ? 'Entrée en stock enregistrée.' : 'Sortie de stock enregistrée.');
    }

    private function validated(Request $request, bool $update = false): array
    {
        return $request->validate([
            'reference' => ['nullable', 'string', 'max:100'],
            'name' => ['required', 'string', 'max:255'],
            'quantity' => [$update ? 'sometimes' : 'required', 'integer', 'min:0', 'max:99999'],
            'min_threshold' => ['required', 'integer', 'min:0', 'max:99999'],
            'equipment_ids' => ['nullable', 'array'],
            'equipment_ids.*' => ['uuid', 'exists:equipment,id'],
        ], [], ['name' => 'désignation', 'quantity' => 'quantité disponible', 'min_threshold' => 'seuil minimal']);
    }
}
