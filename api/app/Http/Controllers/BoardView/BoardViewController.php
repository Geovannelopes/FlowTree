<?php

namespace App\Http\Controllers\BoardView;

use App\DTOs\BoardView\BoardViewDTO;
use App\Http\Controllers\Controller;
use App\Http\Requests\BoardView\BoardViewRequest;
use App\Services\BoardView\BoardViewService;
use Illuminate\Http\JsonResponse;

class BoardViewController extends Controller
{
    public function __construct(private BoardViewService $service) {}

    public function index(string $projectUuid): JsonResponse { return $this->service->list($projectUuid); }

    public function store(BoardViewRequest $request, string $projectUuid): JsonResponse
    {
        return $this->service->create($projectUuid, BoardViewDTO::fromRequest($request->validated()));
    }

    public function update(BoardViewRequest $request, string $projectUuid, string $uuid): JsonResponse
    {
        return $this->service->update($projectUuid, $uuid, BoardViewDTO::fromRequest($request->validated()));
    }

    public function destroy(string $projectUuid, string $uuid): JsonResponse { return $this->service->delete($projectUuid, $uuid); }
}
