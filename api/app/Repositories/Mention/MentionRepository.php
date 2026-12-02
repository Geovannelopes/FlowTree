<?php

namespace App\Repositories\Mention;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class MentionRepository
{
    private function eligible(): Builder
    {
        return User::query()->where('is_active', true)->where(fn ($query) => $query
            ->where('is_admin', true)->orWhereHas('modules', fn ($module) => $module->where('slug', 'tasks')));
    }

    public function list(): Collection
    {
        return $this->eligible()->orderBy('name')->orderBy('id')->get(['id', 'uuid', 'name', 'avatar']);
    }

    public function byUuids(array $uuids): Collection
    {
        return $this->eligible()->whereIn('uuid', $uuids)->get();
    }
}
