<?php

namespace App\Models;

use App\Enums\CheckResult;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnalysisCheck extends Model
{
    use HasUuids;

    protected $fillable = ['analysis_hypothesis_id', 'label', 'reference', 'result', 'note'];

    protected function casts(): array
    {
        return ['result' => CheckResult::class];
    }

    public function hypothesis(): BelongsTo
    {
        return $this->belongsTo(AnalysisHypothesis::class, 'analysis_hypothesis_id');
    }
}
