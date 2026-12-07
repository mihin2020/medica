<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class RequestAttachment extends Model
{
    use HasUuids;

    protected $fillable = ['maintenance_request_id', 'path', 'original_name', 'mime_type', 'size'];
}
