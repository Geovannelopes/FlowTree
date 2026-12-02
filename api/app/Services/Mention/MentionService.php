<?php

namespace App\Services\Mention;

use App\Repositories\Mention\MentionRepository;
use App\Services\Project\ProjectService;
use App\Support\MentionTokens;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class MentionService
{
    public function __construct(private MentionRepository $repository, private ProjectService $projects) {}

    public function list(string $projectUuid): JsonResponse
    {
        $this->projects->find($projectUuid);

        return response()->json(['data' => $this->repository->list()->map(fn ($user) => [
            'uuid' => $user->uuid, 'name' => $user->name, 'avatar_url' => $user->avatar_url,
        ])]);
    }

    public function resolve(string $body): Collection
    {
        $uuids = MentionTokens::uuids($body);
        if (count($uuids) > 20) throw ValidationException::withMessages(['body' => ['Mencione no máximo 20 pessoas por comentário.']]);
        $users = $this->repository->byUuids($uuids);
        if ($users->count() !== count($uuids)) {
            throw ValidationException::withMessages(['body' => ['Uma pessoa mencionada não está mais disponível. Remova a menção ou selecione outra pessoa.']]);
        }

        return $users;
    }
}
