<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AnalysisHypothesis extends Model
{
    use HasUuids;

    protected $table = 'analysis_hypotheses';

    protected $fillable = [
        'analysis_id', 'rule_id', 'rule_code', 'rule_version', 'rank', 'title', 'satisfied', 'total', 'justification',
    ];

    protected function casts(): array
    {
        return ['justification' => 'array'];
    }

    public function analysis(): BelongsTo
    {
        return $this->belongsTo(Analysis::class);
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(Rule::class);
    }

    public function checks(): HasMany
    {
        return $this->hasMany(AnalysisCheck::class);
    }
}
