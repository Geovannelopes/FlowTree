<?php

namespace App\Services\Checklist;

use App\DTOs\Checklist\ChecklistItemDTO;
use App\Events\Project\CardChanged;
use App\Http\Resources\ChecklistItemResource;
use App\Models\Card;
use App\Models\ChecklistItem;
use App\Repositories\Checklist\ChecklistRepository;
use App\Services\Card\CardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ChecklistService
{
    public function __construct(private ChecklistRepository $repository, private CardService $cards) {}

    public function list(string $cardUuid): JsonResponse
    {
        return response()->json(['data' => ChecklistItemResource::collection($this->repository->list($this->cards->find($cardUuid)))]);
    }

    public function create(string $cardUuid, ChecklistItemDTO $dto): JsonResponse
    {
        $card = $this->cards->find($cardUuid);
        $item = DB::transaction(function () use ($card, $dto) {
            $this->repository->lockCard($card);
            $items = $this->repository->list($card);
            if ($items->count() >= 200) throw ValidationException::withMessages(['title' => ['O checklist aceita até 200 etapas.']]);
            $item = $this->repository->create($card, $dto, $items->count());
            $this->changed($card);
            return $item;
        });

        return response()->json(['data' => new ChecklistItemResource($item)], 201);
    }

    public function update(string $cardUuid, string $uuid, ChecklistItemDTO $dto): JsonResponse
    {
        $card = $this->cards->find($cardUuid);
        $item = DB::transaction(function () use ($card, $uuid, $dto) {
            $this->repository->lockCard($card);
            $item = $this->repository->update($this->find($card, $uuid), $dto);
            $this->changed($card);
            return $item;
        });

        return response()->json(['data' => new ChecklistItemResource($item)]);
    }

    public function delete(string $cardUuid, string $uuid): JsonResponse
    {
        $card = $this->cards->find($cardUuid);
        DB::transaction(function () use ($card, $uuid) {
            $this->repository->lockCard($card);
            $this->repository->delete($this->find($card, $uuid));
            $items = $this->repository->list($card);
            $this->repository->reorder($items, $items->pluck('uuid')->all());
            $this->changed($card);
        });

        return response()->json(null, 204);
    }

    public function reorder(string $cardUuid, array $uuids): JsonResponse
    {
        $card = $this->cards->find($cardUuid);
        DB::transaction(function () use ($card, $uuids) {
            $this->repository->lockCard($card);
            $items = $this->repository->list($card);
            if ($items->count() !== count($uuids) || $items->pluck('uuid')->diff($uuids)->isNotEmpty()) {
                throw ValidationException::withMessages(['item_uuids' => ['Informe todas e somente as etapas desta tarefa.']]);
            }
            $this->repository->reorder($items, $uuids);
            $this->changed($card);
        });

        return $this->list($cardUuid);
    }

    private function find(Card $card, string $uuid): ChecklistItem
    {
        return $this->repository->find($card, $uuid) ?? throw new HttpException(404, 'Etapa não encontrada nesta tarefa!');
    }

    private function changed(Card $card): void
    {
        DB::afterCommit(fn () => broadcast(new CardChanged($card->project->uuid, $card->uuid, 'updated'))->toOthers());
    }
}
