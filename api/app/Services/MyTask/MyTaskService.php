<?php

namespace App\Services\MyTask;

use App\DTOs\MyTask\MyTaskFilterDTO;
use App\Http\Resources\MyTaskResource;
use App\Repositories\MyTask\MyTaskRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class MyTaskService
{
    public function __construct(private MyTaskRepository $repository) {}

    public function list(MyTaskFilterDTO $filter): JsonResponse
    {
        $today = now()->toDateString();
        request()->attributes->set('my_tasks_today', $today);
        $query = $this->repository->base(Auth::user(), $filter);
        $summary = $this->repository->summary(clone $query, $today);

        return MyTaskResource::collection($this->repository->paginate($query, $filter, $today))
            ->additional(['summary' => $summary, 'today' => $today])->response();
    }
}
