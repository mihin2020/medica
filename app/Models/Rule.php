<?php

namespace App\Models;

use App\Enums\RuleStatus;
use App\Enums\RuleType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Règle explicite de la base de connaissances.
 *
 * conditions : [{field, operator, value}]
 *   field     : symptom | answer.<clé> | impact | criticality | error_code | history.part_replaced_days | history.reports_60d
 *   operator  : has | eq | neq | gte | lte | filled
 * actions (diagnostic) : {checks: [{label, reference}], documents: [..]}
 * actions (priorité)   : {priority: urgent|high|normal|low}
 * actions (alerte)     : {event, days?, threshold?}
 */
class Rule extends Model
{
    use HasUuids;

    protected $fillable = [
        'code', 'type', 'category_id', 'title', 'summary', 'status', 'version_major', 'version_minor',
        'conditions', 'actions', 'recommendation_level', 'notify_technician', 'source',
        'validated_by', 'validated_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'type' => RuleType::class,
            'status' => RuleStatus::class,
            'conditions' => 'array',
            'actions' => 'array',
            'notify_technician' => 'boolean',
            'validated_at' => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(EquipmentCategory::class, 'category_id');
    }

    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(RuleVersion::class)->latest('id');
    }

    public function hypotheses(): HasMany
    {
        return $this->hasMany(AnalysisHypothesis::class);
    }

    public function getVersionAttribute(): string
    {
        return 'v'.$this->version_major.'.'.$this->version_minor;
    }

    public function scopeValidated(Builder $query): Builder
    {
        return $query->where('status', RuleStatus::Validated);
    }

    public function scopeOfType(Builder $query, RuleType $type): Builder
    {
        return $query->where('type', $type);
    }

    public function snapshot(): array
    {
        return $this->only([
            'code', 'type', 'category_id', 'title', 'summary', 'status', 'conditions', 'actions',
            'recommendation_level', 'notify_technician', 'source',
        ]);
    }
}
