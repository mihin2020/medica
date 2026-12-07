<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RequestAnswer extends Model
{
    use HasUuids;

    protected $fillable = ['maintenance_request_id', 'question_id', 'value'];

    public function question(): BelongsTo
    {
        return $this->belongsTo(DiagnosticQuestion::class, 'question_id');
    }
}
