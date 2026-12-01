<?php

namespace App\Services\BoardView;

use App\DTOs\BoardView\BoardViewDTO;
use App\Http\Resources\BoardViewResource;
use App\Models\BoardView;
use App\Repositories\BoardView\BoardViewRepository;
use App\Services\Project\ProjectService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\HttpException;

class BoardViewService
{
    public function __construct(private BoardViewRepository $repository, private ProjectService $projects) {}

    public function list(string $projectUuid): JsonResponse
    {
        return response()->json(['data' => BoardViewResource::collection($this->repository->list($this->projects->find($projectUuid), Auth::id()))]);
    }

    public function create(string $projectUuid, BoardViewDTO $dto): JsonResponse
    {
        $view = $this->repository->create($this->projects->find($projectUuid), Auth::id(), $dto);
        return response()->json(['data' => new BoardViewResource($view)], 201);
    }

    public function update(string $projectUuid, string $uuid, BoardViewDTO $dto): JsonResponse
    {
        return response()->json(['data' => new BoardViewResource($this->repository->update($this->find($projectUuid, $uuid), $dto))]);
    }

    public function delete(string $projectUuid, string $uuid): JsonResponse
    {
        $this->repository->delete($this->find($projectUuid, $uuid));
        return response()->json(null, 204);
    }

    private function find(string $projectUuid, string $uuid): BoardView
    {
        return $this->repository->find($this->projects->find($projectUuid), Auth::id(), $uuid)
            ?? throw new HttpException(404, 'Visualização não encontrada.');
    }
}
