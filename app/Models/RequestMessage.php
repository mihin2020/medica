<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RequestMessage extends Model
{
    use HasUuids;

    protected $fillable = ['maintenance_request_id', 'user_id', 'author_name', 'body'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
