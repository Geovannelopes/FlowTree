<?php

namespace App\Repositories\MyTask;

use App\DTOs\MyTask\MyTaskFilterDTO;
use App\Models\Card;
use App\Models\User;
use App\Repositories\Card\CardRepository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class MyTaskRepository
{
    public function base(User $user, MyTaskFilterDTO $filter): Builder
    {
        return Card::query()->where('assignee_id', $user->id)
            ->whereHas('project', fn ($q) => $q->where('is_archived', false))
            ->when($filter->projectUuid, fn ($q, $uuid) => $q->whereHas('project', fn ($p) => $p->where('uuid', $uuid)))
            ->when($filter->priority, fn ($q, $priority) => $q->where('priority', $priority))
            ->when($filter->search !== null && $filter->search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('title', 'like', '%'.$filter->search.'%')->orWhere('description', 'like', '%'.$filter->search.'%')));
    }

    public function inBucket(Builder $query, string $bucket, string $today): Builder
    {
        if ($bucket === 'completed') return $query->whereNotNull('completed_at');
        $query->whereNull('completed_at');

        return match ($bucket) {
            'overdue' => $query->whereDate('due_date', '<', $today),
            'today' => $query->whereDate('due_date', $today),
            'upcoming' => $query->whereDate('due_date', '>', $today),
            'no_date' => $query->whereNull('due_date'),
            default => $query,
        };
    }

    public function summary(Builder $query, string $today): array
    {
        $counts = [];
        foreach (['all', 'overdue', 'today', 'upcoming', 'no_date', 'completed'] as $bucket) {
            $counts[$bucket] = $this->inBucket(clone $query, $bucket, $today)->count();
        }

        return $counts;
    }

    public function paginate(Builder $query, MyTaskFilterDTO $filter, string $today): LengthAwarePaginator
    {
        return $this->inBucket($query, $filter->bucket, $today)
            ->with([...CardRepository::BOARD_RELATIONS, 'project'])
            ->withCount(['comments', 'attachments', 'checklistItems', 'checklistCompleted'])
            ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')->orderBy('due_date')->orderBy('id')
            ->paginate($filter->perPage)->withQueryString();
    }
}
