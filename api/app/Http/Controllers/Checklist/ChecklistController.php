<?php

namespace App\Http\Controllers\Checklist;

use App\DTOs\Checklist\ChecklistItemDTO;
use App\Http\Controllers\Controller;
use App\Http\Requests\Checklist\ChecklistItemRequest;
use App\Http\Requests\Checklist\ChecklistReorderRequest;
use App\Services\Checklist\ChecklistService;
use Illuminate\Http\JsonResponse;

class ChecklistController extends Controller
{
    public function __construct(private ChecklistService $service) {}
    public function index(string $cardUuid): JsonResponse { return $this->service->list($cardUuid); }
    public function store(ChecklistItemRequest $request, string $cardUuid): JsonResponse
    {
        return $this->service->create($cardUuid, ChecklistItemDTO::fromRequest($request->validated()));
    }
    public function update(ChecklistItemRequest $request, string $cardUuid, string $itemUuid): JsonResponse
    {
        return $this->service->update($cardUuid, $itemUuid, ChecklistItemDTO::fromRequest($request->validated()));
    }
    public function destroy(string $cardUuid, string $itemUuid): JsonResponse { return $this->service->delete($cardUuid, $itemUuid); }
    public function reorder(ChecklistReorderRequest $request, string $cardUuid): JsonResponse
    {
        return $this->service->reorder($cardUuid, $request->validated('item_uuids'));
    }
}
