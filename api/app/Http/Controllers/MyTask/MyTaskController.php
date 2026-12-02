<?php

namespace App\Http\Controllers\MyTask;

use App\DTOs\MyTask\MyTaskFilterDTO;
use App\Http\Controllers\Controller;
use App\Http\Requests\MyTask\MyTaskRequest;
use App\Services\MyTask\MyTaskService;
use Illuminate\Http\JsonResponse;

class MyTaskController extends Controller
{
    public function __construct(private MyTaskService $service) {}
    public function index(MyTaskRequest $request): JsonResponse
    {
        return $this->service->list(MyTaskFilterDTO::fromRequest($request->validated()));
    }
}
