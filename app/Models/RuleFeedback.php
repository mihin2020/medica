<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RuleFeedback extends Model
{
    use HasUuids;

    protected $table = 'rule_feedback';

    protected $fillable = ['rule_id', 'request_id', 'user_id', 'verdict', 'comment', 'is_processed'];

    public const VERDICTS = [
        'correct' => 'La règle est correcte',
        'incomplete' => 'La règle est incomplète',
        'incorrect' => 'La règle est incorrecte',
        'new_case' => 'Nouvelle situation non couverte',
    ];

    protected function casts(): array
    {
        return ['is_processed' => 'boolean'];
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(Rule::class);
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(MaintenanceRequest::class, 'request_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
