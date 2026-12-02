<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class MyTaskResource extends CardResource
{
    public function toArray(Request $request): array
    {
        $due = $this->due_date?->toDateString();
        $today = $request->attributes->get('my_tasks_today', now()->toDateString());
        $bucket = match (true) {
            $this->completed_at !== null => 'completed',
            $due === null => 'no_date',
            $due < $today => 'overdue',
            $due === $today => 'today',
            default => 'upcoming',
        };

        return [...parent::toArray($request),
            'project' => ['uuid' => $this->project->uuid, 'name' => $this->project->name, 'color' => $this->project->color],
            'column' => ['uuid' => $this->column->uuid, 'name' => $this->column->name, 'color' => $this->column->color],
            'due_bucket' => $bucket];
    }
}
