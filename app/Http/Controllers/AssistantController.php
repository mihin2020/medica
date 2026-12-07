<?php

namespace App\Http\Controllers;

use App\Models\AssistantQuery;
use App\Models\Document;
use App\Models\Equipment;
use App\Services\Assistant\DocumentAssistant;
use App\Support\Present;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AssistantController extends Controller
{
    public function index(Request $request, DocumentAssistant $assistant): Response
    {
        $user = $request->user();
        $equipment = Equipment::query()->visibleTo($user)->with(['organization', 'category'])->withCount('documents')->orderBy('name')->get();
        $selected = $equipment->firstWhere('code', $request->query('equipement'));

        return Inertia::render('Assistant/Index', [
            'enabled' => $assistant->enabled(),
            'equipment' => $equipment->map(fn (Equipment $e) => [
                'id' => $e->id, 'code' => $e->code, 'name' => $e->name, 'category' => $e->category?->name,
                'organization' => $e->organization?->short_name, 'documents' => $e->documents_count,
            ]),
            'selected' => $selected?->code,
            'initialQuestion' => mb_substr((string) $request->query('q', ''), 0, 500),
            'documentsCount' => Document::query()
                ->when($user->isScopedToOrganization(), fn ($d) => $d->where(fn ($w) => $w->whereNull('equipment_id')
                    ->orWhereHas('equipment', fn ($e) => $e->where('organization_id', $user->organization_id))))
                ->has('pageContents')->count(),
            'recent' => AssistantQuery::query()->where('user_id', $user->id)->with('equipment')->latest()->limit(8)->get()
                ->map(fn (AssistantQuery $q) => [
                    'id' => $q->id, 'question' => $q->question, 'answer' => $q->answer, 'mode' => $q->mode, 'sources' => $q->sources ?? [],
                    'equipment' => $q->equipment?->code, 'when' => Present::human($q->created_at),
                ]),
        ]);
    }

    public function ask(Request $request, DocumentAssistant $assistant): JsonResponse
    {
        $data = $request->validate([
            'question' => ['required', 'string', 'min:3', 'max:1000'],
            'equipment' => ['nullable', 'string', 'max:20'],
            'history' => ['nullable', 'array', 'max:6'],
            'history.*.question' => ['required', 'string', 'max:1000'],
            'history.*.answer' => ['required', 'string', 'max:6000'],
        ], [], ['question' => 'question']);

        $equipment = filled($data['equipment'] ?? null)
            ? Equipment::query()->visibleTo($request->user())->with('category')->where('code', $data['equipment'])->firstOrFail()
            : null;

        return response()->json($assistant->ask(trim($data['question']), $request->user(), $equipment, $data['history'] ?? []));
    }
}
