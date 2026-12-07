<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class InterventionAttachment extends Model
{
    use HasUuids;

    protected $fillable = ['intervention_id', 'path', 'original_name'];
}
