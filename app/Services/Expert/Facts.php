<?php

namespace App\Services\Expert;

use App\Enums\RequestStatus;
use App\Models\DiagnosticQuestion;
use App\Models\Intervention;
use App\Models\MaintenanceRequest;
use Illuminate\Support\Carbon;

/**
 * Faits observés sur lesquels les règles sont évaluées.
 * Seules les informations réellement déclarées ou enregistrées y figurent :
 * le moteur ne déduit rien qui ne soit pas dans les faits.
 */
final class Facts
{
    /**
     * @param  list<string>  $symptoms
     * @param  array<string,string>  $answers  clé de question => valeur
     * @param  array{part_replaced_days:?int, reports_60d:int, last_parts:?string, last_parts_date:?string}  $history
     */
    public function __construct(
        public readonly array $symptoms,
        public readonly array $answers,
        public readonly ?string $impact,
        public readonly ?string $criticality,
        public readonly ?string $errorCode,
        public readonly string $type,
        public readonly array $history,
    ) {}

    public static function fromRequest(MaintenanceRequest $request): self
    {
        $request->loadMissing(['answers.question', 'equipment']);

        $answers = $request->answers
            ->mapWithKeys(fn ($a) => [$a->question->key => $a->value])
            ->all();

        return new self(
            symptoms: $request->symptoms ?? [],
            answers: $answers,
            impact: $request->impact?->value,
            criticality: $request->equipment?->criticality?->value,
            errorCode: $request->error_code,
            type: $request->type,
            history: $request->equipment ? self::historyFor($request->equipment_id, $request->id) : [
                'part_replaced_days' => null, 'reports_60d' => 0, 'last_parts' => null, 'last_parts_date' => null,
            ],
        );
    }

    /** Faits utilisés avant la création de la demande (choix des questions, priorité). */
    public static function fromInput(array $input, ?string $criticality): self
    {
        return new self(
            symptoms: $input['symptoms'] ?? [],
            answers: $input['answers'] ?? [],
            impact: $input['impact'] ?? null,
            criticality: $criticality,
            errorCode: $input['error_code'] ?? null,
            type: $input['type'] ?? 'report',
            history: ['part_replaced_days' => null, 'reports_60d' => 0, 'last_parts' => null, 'last_parts_date' => null],
        );
    }

    private static function historyFor(string $equipmentId, ?string $excludeRequestId): array
    {
        $lastWithParts = Intervention::query()
            ->where('equipment_id', $equipmentId)
            ->whereHas('parts')
            ->with('parts')
            ->latest('performed_at')
            ->first();

        $reports = MaintenanceRequest::query()
            ->where('equipment_id', $equipmentId)
            ->where('type', 'report')
            ->where('status', '!=', RequestStatus::Cancelled)
            ->where('created_at', '>=', Carbon::now()->subDays(60))
            ->count();

        return [
            'part_replaced_days' => $lastWithParts ? (int) $lastWithParts->performed_at->diffInDays(Carbon::today()) : null,
            'reports_60d' => $reports,
            'last_parts' => $lastWithParts?->parts->pluck('name')->implode(', '),
            'last_parts_date' => $lastWithParts?->performed_at->format('d/m/Y'),
        ];
    }

    /** Valeur d'un champ de condition. */
    public function get(string $field): mixed
    {
        return match (true) {
            $field === 'symptom' => $this->symptoms,
            str_starts_with($field, 'answer.') => $this->answers[substr($field, 7)] ?? null,
            $field === 'impact' => $this->impact,
            $field === 'criticality' => $this->criticality,
            $field === 'error_code' => $this->errorCode,
            $field === 'type' => $this->type,
            str_starts_with($field, 'history.') => $this->history[substr($field, 8)] ?? null,
            default => null,
        };
    }

    public static function questionKeys(): array
    {
        return DiagnosticQuestion::query()->pluck('key')->all();
    }
}
