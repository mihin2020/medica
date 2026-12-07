<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Analysis extends Model
{
    use HasUuids;

    protected $fillable = [
        'maintenance_request_id', 'ruleset_version', 'rules_evaluated', 'rules_applicable', 'is_covered',
        'history_notes', 'sources', 'decision', 'decision_hypothesis_id', 'decision_other_cause',
        'decision_comment', 'decided_by', 'decided_at',
    ];

    public const DECISIONS = [
        'confirm' => 'Confirmer',
        'correct' => 'Corriger',
        'reject' => 'Rejeter',
        'request_info' => 'Demander des informations',
    ];

    protected function casts(): array
    {
        return [
            'is_covered' => 'boolean',
            'history_notes' => 'array',
            'sources' => 'array',
            'decided_at' => 'datetime',
        ];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(MaintenanceRequest::class, 'maintenance_request_id');
    }

    public function hypotheses(): HasMany
    {
        return $this->hasMany(AnalysisHypothesis::class)->orderBy('rank');
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function decisionHypothesis(): BelongsTo
    {
        return $this->belongsTo(AnalysisHypothesis::class, 'decision_hypothesis_id');
    }
}
