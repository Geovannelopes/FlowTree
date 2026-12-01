<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;

class BoardView extends Model
{
    use HasUuid;

    protected $fillable = ['project_id', 'user_id', 'name', 'settings'];
    protected $casts = ['settings' => 'array'];
}
