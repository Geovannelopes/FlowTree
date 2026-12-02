<?php

namespace App\Repositories\Checklist;

use App\DTOs\Checklist\ChecklistItemDTO;
use App\Models\Card;
use App\Models\ChecklistItem;
use Illuminate\Database\Eloquent\Collection;

class ChecklistRepository
{
    public function lockCard(Card $card): Card
    {
        return Card::query()->whereKey($card->id)->lockForUpdate()->firstOrFail();
    }

    public function list(Card $card): Collection
    {
        return $card->checklistItems()->get();
    }

    public function find(Card $card, string $uuid): ?ChecklistItem
    {
        return $card->checklistItems()->where('uuid', $uuid)->first();
    }

    public function create(Card $card, ChecklistItemDTO $dto, int $position): ChecklistItem
    {
        return $card->checklistItems()->create([...$dto->toArray(), 'position' => $position]);
    }

    public function update(ChecklistItem $item, ChecklistItemDTO $dto): ChecklistItem
    {
        $values = $dto->toArray();
        if (array_key_exists('is_completed', $values)) {
            $values['completed_at'] = $values['is_completed'] ? ($item->completed_at ?? now()) : null;
        }
        $item->update($values);

        return $item;
    }

    public function delete(ChecklistItem $item): void { $item->delete(); }

    public function reorder(Collection $items, array $uuids): void
    {
        $byUuid = $items->keyBy('uuid');
        foreach ($uuids as $position => $uuid) $byUuid[$uuid]->update(['position' => $position]);
    }
}
