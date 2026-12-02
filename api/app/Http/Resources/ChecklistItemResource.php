<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ChecklistItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['uuid' => $this->uuid, 'title' => $this->title, 'is_completed' => $this->is_completed,
            'position' => $this->position, 'completed_at' => $this->completed_at];
    }
}
