<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChecklistItem extends Model
{
    use HasUuid;

    protected $fillable = ['card_id', 'title', 'is_completed', 'position', 'completed_at'];
    protected $attributes = ['is_completed' => false, 'position' => 0];
    protected $casts = ['is_completed' => 'boolean', 'position' => 'integer', 'completed_at' => 'datetime'];

    public function card(): BelongsTo
    {
        return $this->belongsTo(Card::class);
    }
}
