<?php

namespace App\Repositories\BoardView;

use App\DTOs\BoardView\BoardViewDTO;
use App\Models\BoardView;
use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class BoardViewRepository
{
    private function owned(Project $project, int $userId): Builder
    {
        return BoardView::query()->where('project_id', $project->id)->where('user_id', $userId);
    }

    public function list(Project $project, int $userId): Collection
    {
        return $this->owned($project, $userId)->orderBy('name')->orderBy('id')->get();
    }

    public function find(Project $project, int $userId, string $uuid): ?BoardView
    {
        return $this->owned($project, $userId)->where('uuid', $uuid)->first();
    }

    public function create(Project $project, int $userId, BoardViewDTO $dto): BoardView
    {
        return BoardView::create(['project_id' => $project->id, 'user_id' => $userId, ...$dto->toArray()]);
    }

    public function update(BoardView $view, BoardViewDTO $dto): BoardView
    {
        $view->update($dto->toArray());
        return $view;
    }

    public function delete(BoardView $view): void
    {
        $view->delete();
    }
}
