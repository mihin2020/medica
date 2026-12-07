<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssistantQuery extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'equipment_id', 'question', 'answer', 'mode', 'sources', 'answered'];

    protected function casts(): array
    {
        return ['sources' => 'array', 'answered' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }
}
