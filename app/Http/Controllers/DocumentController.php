<?php

namespace App\Http\Controllers;

use App\Enums\DocumentType;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Equipment;
use App\Services\DocumentIndexer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    public function index(Request $request, DocumentIndexer $indexer): Response
    {
        $user = $request->user();
        $q = trim((string) $request->query('q', ''));
        $equipmentCode = $request->query('equipement');
        $type = DocumentType::tryFrom((string) $request->query('type'))?->value;
        $equipment = $equipmentCode ? Equipment::query()->visibleTo($user)->where('code', $equipmentCode)->first() : null;

        $results = $q !== '' ? $indexer->search($q, $equipment?->id, $type) : collect();
        // Restreint aux documents des équipements visibles par l'utilisateur.
        if ($user->isScopedToOrganization() && $results->isNotEmpty()) {
            $allowed = Document::query()->whereIn('id', $results->pluck('document_id'))
                ->where(fn ($d) => $d->whereNull('equipment_id')->orWhereHas('equipment', fn ($e) => $e->where('organization_id', $user->organization_id)))
                ->pluck('id')->all();
            $results = $results->whereIn('document_id', $allowed)->values();
        }

        $typeCounts = $q !== '' ? collect(DocumentType::cases())->map(fn (DocumentType $t) => [
            ...$t->toArray(),
            'count' => $indexer->search($q, $equipment?->id, $t->value)->count(),
        ]) : collect(DocumentType::options())->map(fn ($t) => [...$t, 'count' => null]);

        return Inertia::render('Documents/Index', [
            'filters' => ['q' => $q, 'equipement' => $equipment?->code, 'type' => $type],
            'results' => $results,
            'terms' => collect(preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY))->filter(fn ($t) => mb_strlen($t) >= 2)->values(),
            'typeCounts' => $typeCounts,
            'equipmentOptions' => Equipment::query()->visibleTo($user)->orderBy('name')->get(['id', 'code', 'name'])
                ->map(fn ($e) => ['code' => $e->code, 'label' => "{$e->code} · {$e->name}"]),
            'library' => $q === '' ? Document::query()->with('equipment.organization')->withCount('pageContents')
                ->when($user->isScopedToOrganization(), fn ($d) => $d->whereHas('equipment', fn ($e) => $e->where('organization_id', $user->organization_id)))
                ->when($equipment, fn ($d) => $d->where('equipment_id', $equipment->id))
                ->when($type, fn ($d) => $d->where('type', $type))
                ->latest()->paginate(15)->withQueryString()
                ->through(fn (Document $d) => $this->row($d)) : null,
            'documentTypes' => DocumentType::options(),
            'uploadEquipment' => $user->can('equipment.manage') ? Equipment::query()->orderBy('name')->get(['id', 'code', 'name']) : [],
            'canManage' => $user->can('equipment.manage'),
        ]);
    }

    public function store(Request $request, DocumentIndexer $indexer): RedirectResponse
    {
        $data = $request->validate([
            'equipment_id' => ['required', 'uuid', 'exists:equipment,id'],
            'type' => ['required', Rule::enum(DocumentType::class)],
            'title' => ['required', 'string', 'max:255'],
            'version' => ['nullable', 'string', 'max:50'],
            'note' => ['nullable', 'string', 'max:255'],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:51200'],
        ], ['file.max' => 'Le fichier doit faire 50 Mo au maximum.'], ['file' => 'fichier', 'title' => 'titre', 'type' => 'type de document']);

        $file = $request->file('file');
        $document = Document::create([
            'equipment_id' => $data['equipment_id'],
            'type' => $data['type'],
            'title' => $data['title'],
            'version' => $data['version'] ?? null,
            'note' => $data['note'] ?? null,
            'file_path' => $file->store('documents', 'local'),
            'mime_type' => $file->getMimeType(),
            'uploaded_by' => $request->user()->id,
        ]);

        $pages = $indexer->index($document);
        AuditLog::record('document.created', "Document « {$document->title} » ajouté", $document);

        return back()->with('success', $pages > 0
            ? "Document ajouté : {$pages} page(s) indexée(s) pour la recherche."
            : 'Document ajouté. Son contenu n’a pas pu être indexé (document scanné ou non PDF) : il reste consultable.');
    }

    /** Modification des informations ; un nouveau fichier remplace l'ancien et relance l'indexation. */
    public function update(Request $request, Document $document, DocumentIndexer $indexer): RedirectResponse
    {
        $data = $request->validate([
            'equipment_id' => ['required', 'uuid', 'exists:equipment,id'],
            'type' => ['required', Rule::enum(DocumentType::class)],
            'title' => ['required', 'string', 'max:255'],
            'version' => ['nullable', 'string', 'max:50'],
            'note' => ['nullable', 'string', 'max:255'],
            'file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:51200'],
        ], ['file.max' => 'Le fichier doit faire 50 Mo au maximum.'], ['file' => 'fichier', 'title' => 'titre', 'type' => 'type de document']);

        $document->fill(collect($data)->except('file')->all());
        $message = 'Document enregistré.';

        if ($file = $request->file('file')) {
            $old = $document->file_path;
            $document->fill(['file_path' => $file->store('documents', 'local'), 'mime_type' => $file->getMimeType()]);
            $document->save();
            if ($old) {
                Storage::disk('local')->delete($old);
            }
            $document->pageContents()->delete();
            $pages = $indexer->index($document);
            $message = $pages > 0
                ? "Document enregistré : nouveau fichier indexé ({$pages} page(s))."
                : 'Document enregistré. Le nouveau fichier n’a pas pu être indexé (document scanné ou non PDF).';
        } else {
            $document->save();
        }
        AuditLog::record('document.updated', "Document « {$document->title} » modifié", $document);

        return back()->with('success', $message);
    }

    public function show(Request $request, Document $document): Response
    {
        $this->authorizeVisible($request, $document);
        $document->load(['equipment', 'pageContents' => fn ($q) => $q->orderBy('page_number')]);

        return Inertia::render('Documents/Show', [
            'document' => [
                'id' => $document->id, 'title' => $document->title, 'type' => $document->type->toArray(),
                'version' => $document->version, 'pages' => $document->pages, 'note' => $document->note,
                'equipment' => $document->equipment ? ['code' => $document->equipment->code, 'name' => $document->equipment->name] : null,
                'file_url' => $document->file_path ? route('documents.file', $document) : null,
                'is_pdf' => $document->mime_type === 'application/pdf',
            ],
            'page' => $request->integer('page') ?: null,
            'contents' => $document->pageContents->map(fn ($p) => ['page' => $p->page_number, 'section' => $p->section, 'content' => $p->content]),
            'canDelete' => $request->user()->can('equipment.manage'),
            'edit' => $request->user()->can('equipment.manage') ? [
                'equipment_id' => $document->equipment_id, 'type' => $document->type->value, 'title' => $document->title,
                'version' => $document->version, 'note' => $document->note,
            ] : null,
            'documentTypes' => DocumentType::options(),
            'uploadEquipment' => $request->user()->can('equipment.manage') ? Equipment::query()->orderBy('name')->get(['id', 'code', 'name']) : [],
        ]);
    }

    public function file(Request $request, Document $document): StreamedResponse
    {
        $this->authorizeVisible($request, $document);
        abort_unless($document->file_path && Storage::disk('local')->exists($document->file_path), 404);

        return Storage::disk('local')->response($document->file_path, str($document->title)->slug().'.'.pathinfo($document->file_path, PATHINFO_EXTENSION), [
            'Content-Disposition' => 'inline',
        ]);
    }

    public function destroy(Document $document): RedirectResponse
    {
        $equipment = $document->equipment;
        if ($document->file_path) {
            Storage::disk('local')->delete($document->file_path);
        }
        AuditLog::record('document.deleted', "Document « {$document->title} » supprimé", $equipment);
        $fromViewer = str_contains(url()->previous(), '/documents/'.$document->id);
        $document->delete();

        // Depuis la liste ou la fiche équipement : on y reste. Depuis la visionneuse : retour à la liste.
        return $fromViewer
            ? redirect()->route('documents.index')->with('success', "Document « {$document->title} » supprimé.")
            : back()->with('success', "Document « {$document->title} » supprimé.");
    }

    private function row(Document $d): array
    {
        return [
            'id' => $d->id, 'title' => $d->title, 'type' => $d->type->toArray(), 'version' => $d->version, 'note' => $d->note,
            'equipment_id' => $d->equipment_id,
            'equipment' => $d->equipment ? ['code' => $d->equipment->code, 'name' => $d->equipment->name, 'organization' => $d->equipment->organization?->short_name] : null,
            'pages' => $d->pages, 'indexed' => $d->page_contents_count, 'has_file' => (bool) $d->file_path,
            'added' => $d->created_at?->format('d/m/Y'),
        ];
    }

    private function authorizeVisible(Request $request, Document $document): void
    {
        $user = $request->user();
        if ($user->isScopedToOrganization() && $document->equipment_id) {
            abort_unless($document->equipment()->value('organization_id') === $user->organization_id, 404);
        }
    }
}
