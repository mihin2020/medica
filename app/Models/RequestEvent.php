<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RequestEvent extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['maintenance_request_id', 'user_id', 'type', 'from_value', 'to_value', 'note'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
