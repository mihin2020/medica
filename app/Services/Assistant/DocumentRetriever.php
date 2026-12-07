<?php

namespace App\Services\Assistant;

use App\Models\DocumentPage;
use App\Models\Equipment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Sélectionne les pages de documentation les plus pertinentes pour une question.
 * Périmètre : uniquement les documents visibles par l'utilisateur ; si un équipement est choisi,
 * ses documents et les documents généraux de sa catégorie. Aucune source extérieure.
 */
class DocumentRetriever
{
    /** Mots vides français : ignorés pour la recherche. */
    private const STOPWORDS = [
        'les', 'des', 'une', 'est', 'que', 'qui', 'quoi', 'pour', 'par', 'sur', 'dans', 'avec', 'sans', 'pas', 'plus', 'moins',
        'mon', 'ton', 'son', 'mes', 'tes', 'ses', 'nos', 'vos', 'leur', 'leurs', 'cette', 'ces', 'cet', 'aux', 'du', 'de', 'la', 'le',
        'il', 'elle', 'ils', 'elles', 'on', 'je', 'tu', 'nous', 'vous', 'et', 'ou', 'où', 'un', 'en', 'au', 'ce', 'se', 'sa', 'ne',
        'comment', 'quand', 'quel', 'quelle', 'quels', 'quelles', 'faut', 'faire', 'fait', 'dois', 'doit', 'peut', 'peux', 'puis',
        'être', 'avoir', 'été', 'sont', 'ont', 'mais', 'donc', 'car', 'très', 'tout', 'tous', 'toute', 'toutes', 'alors', 'aussi',
        'appareil', 'machine', 'équipement', 'svp', 'merci', 'bonjour', 'quoi', 'pourquoi', 'combien',
    ];

    /**
     * @return Collection<int, array{n:int, page_id:string, document_id:string, title:string, type:string, version:?string,
     *                    equipment:?string, equipment_code:?string, page:int, section:?string, content:string, score:float}>
     */
    public function retrieve(string $question, User $user, ?Equipment $equipment, int $limit = 6): Collection
    {
        $terms = $this->terms($question);
        if ($terms->isEmpty()) {
            return collect();
        }

        $candidates = $this->scope(DocumentPage::query(), $user, $equipment)
            ->with('document.equipment')
            ->where(function (Builder $q) use ($terms) {
                foreach ($terms as $t) {
                    $q->orWhere('content', 'like', '%'.addcslashes($t['raw'], '%_\\').'%');
                }
            })
            ->limit(200)
            ->get();

        if ($candidates->isEmpty()) {
            return collect();
        }

        // Pondération type TF-IDF calculée sur les pages candidates.
        $folded = $candidates->mapWithKeys(fn (DocumentPage $p) => [$p->id => $this->fold($p->content.' '.$p->section.' '.$p->document->title)]);
        $n = $candidates->count();
        $weights = $terms->mapWithKeys(function ($t) use ($folded, $n) {
            $df = $folded->filter(fn ($text) => str_contains($text, $t['folded']))->count();

            return [$t['folded'] => $df ? log(1 + $n / $df) + ($t['code'] ? 2 : 0) : 0];
        });

        return $candidates
            ->map(function (DocumentPage $p) use ($folded, $weights) {
                $text = $folded[$p->id];
                $score = 0.0;
                $matched = 0;
                foreach ($weights as $term => $w) {
                    $tf = substr_count($text, $term);
                    if ($tf > 0) {
                        $matched++;
                        $score += $w * (1 + log($tf));
                    }
                }
                // Bonus aux pages qui couvrent plusieurs mots de la question.
                $score *= 1 + 0.5 * max(0, $matched - 1);

                return [$p, $score];
            })
            ->filter(fn ($row) => $row[1] > 0)
            ->sortByDesc(fn ($row) => $row[1])
            ->take($limit)
            ->values()
            ->map(fn ($row, $i) => [
                'n' => $i + 1,
                'page_id' => $row[0]->id,
                'document_id' => $row[0]->document_id,
                'title' => $row[0]->document->title,
                'type' => $row[0]->document->type->label(),
                'version' => $row[0]->document->version,
                'equipment' => $row[0]->document->equipment?->name,
                'equipment_code' => $row[0]->document->equipment?->code,
                'page' => $row[0]->page_number,
                'section' => $row[0]->section,
                'content' => Str::limit($row[0]->content, 3500, ' …'),
                'score' => round($row[1], 2),
            ]);
    }

    /** Documents visibles par l'utilisateur, restreints à l'équipement choisi et aux documents généraux de sa catégorie. */
    private function scope(Builder $query, User $user, ?Equipment $equipment): Builder
    {
        return $query->whereHas('document', function (Builder $d) use ($user, $equipment) {
            if ($equipment) {
                $d->where(fn ($w) => $w->where('equipment_id', $equipment->id)
                    ->orWhere(fn ($g) => $g->whereNull('equipment_id')->where(fn ($c) => $c->whereNull('category_id')->orWhere('category_id', $equipment->category_id))));
            }
            if ($user->isScopedToOrganization()) {
                $d->where(fn ($w) => $w->whereNull('equipment_id')
                    ->orWhereHas('equipment', fn ($e) => $e->where('organization_id', $user->organization_id)));
            }
        });
    }

    /** @return Collection<int, array{raw:string, folded:string, code:bool}> */
    private function terms(string $question): Collection
    {
        // Codes d'erreur et références (E-14, F2, 2A…) conservés tels quels.
        preg_match_all('/\b[\p{L}]{0,4}-?\d+[\p{L}\d-]*\b/u', $question, $codes);
        $codes = collect($codes[0])->filter(fn ($c) => mb_strlen($c) >= 2)->map(fn ($c) => ['raw' => $c, 'folded' => $this->fold($c), 'code' => true]);

        $words = collect(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($question), -1, PREG_SPLIT_NO_EMPTY))
            ->filter(fn ($w) => mb_strlen($w) >= 3 && ! in_array($w, self::STOPWORDS, true) && ! is_numeric($w))
            // Racine simple : pluriels et terminaisons courantes, pour « fusibles » → « fusible ».
            ->map(fn ($w) => mb_strlen($w) > 5 ? preg_replace('/(s|x|es)$/u', '', $w) : $w)
            ->map(fn ($w) => ['raw' => $w, 'folded' => $this->fold($w), 'code' => false]);

        return $codes->concat($words)->unique('folded')->values();
    }

    private function fold(string $text): string
    {
        return mb_strtolower(Str::ascii($text));
    }
}
