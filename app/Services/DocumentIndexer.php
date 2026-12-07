<?php

namespace App\Services;

use App\Models\Document;
use App\Models\DocumentPage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser;
use Throwable;

/**
 * Indexe le texte d'un PDF page par page et recherche par mots-clés.
 * Les résultats sont des extraits : ils ne constituent jamais une conclusion.
 */
class DocumentIndexer
{
    public function index(Document $document): int
    {
        if (! $document->file_path || $document->mime_type !== 'application/pdf') {
            return 0;
        }

        try {
            $pdf = (new Parser)->parseFile(Storage::disk('local')->path($document->file_path));
            $pages = $pdf->getPages();
        } catch (Throwable $e) {
            Log::warning("Indexation impossible du document {$document->id} : {$e->getMessage()}");

            return 0;
        }

        $document->pageContents()->delete();
        $count = 0;
        foreach ($pages as $i => $page) {
            $text = trim(preg_replace('/\s+/u', ' ', $page->getText()));
            if ($text === '') {
                continue;
            }
            $document->pageContents()->create(['page_number' => $i + 1, 'content' => $text]);
            $count++;
        }
        $document->update(['pages' => count($pages)]);

        return $count;
    }

    /**
     * @return Collection<int, array{document_id:int, title:string, type:string, type_label:string, version:?string,
     *                    equipment:?string, page:int, section:?string, excerpt:string}>
     */
    public function search(string $query, ?string $equipmentId, ?string $type, int $limit = 30): Collection
    {
        $terms = collect(preg_split('/\s+/u', mb_strtolower(trim($query)), -1, PREG_SPLIT_NO_EMPTY))
            ->filter(fn ($t) => mb_strlen($t) >= 2)
            ->unique()
            ->values();

        if ($terms->isEmpty()) {
            return collect();
        }

        $base = DocumentPage::query()
            ->with('document.equipment')
            ->whereHas('document', function ($q) use ($equipmentId, $type) {
                if ($equipmentId) {
                    $q->where('equipment_id', $equipmentId);
                }
                if ($type) {
                    $q->where('type', $type);
                }
            });

        // Tous les mots d'abord ; à défaut, au moins un mot.
        $all = (clone $base)->where(function ($q) use ($terms) {
            foreach ($terms as $t) {
                $q->where('content', 'like', '%'.$this->escape($t).'%');
            }
        })->orderBy('document_id')->orderBy('page_number')->limit($limit)->get();

        $pages = $all->isNotEmpty() ? $all : (clone $base)->where(function ($q) use ($terms) {
            foreach ($terms as $t) {
                $q->orWhere('content', 'like', '%'.$this->escape($t).'%');
            }
        })->orderBy('document_id')->orderBy('page_number')->limit($limit)->get();

        return $pages->map(fn (DocumentPage $p) => [
            'document_id' => $p->document_id,
            'title' => $p->document->title,
            'type' => $p->document->type->value,
            'type_label' => $p->document->type->label(),
            'version' => $p->document->version,
            'equipment' => $p->document->equipment?->name,
            'page' => $p->page_number,
            'section' => $p->section,
            'excerpt' => $this->excerpt($p->content, $terms->all()),
        ]);
    }

    private function excerpt(string $content, array $terms, int $radius = 110): string
    {
        $lower = mb_strtolower($content);
        $pos = null;
        foreach ($terms as $t) {
            $p = mb_strpos($lower, $t);
            if ($p !== false && ($pos === null || $p < $pos)) {
                $pos = $p;
            }
        }
        $pos ??= 0;
        $start = max(0, $pos - $radius);
        $snippet = mb_substr($content, $start, $radius * 2 + 40);

        return ($start > 0 ? '… ' : '').trim($snippet).(mb_strlen($content) > $start + mb_strlen($snippet) ? ' …' : '');
    }

    private function escape(string $term): string
    {
        return addcslashes($term, '%_\\');
    }
}
