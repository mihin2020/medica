<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RuleVersion extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['rule_id', 'version', 'status', 'snapshot', 'change_note', 'user_id'];

    protected function casts(): array
    {
        return ['snapshot' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
