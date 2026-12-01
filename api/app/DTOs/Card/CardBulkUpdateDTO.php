<?php

namespace App\DTOs\Card;

class CardBulkUpdateDTO
{
    public function __construct(public array $cardUuids, public array $changes) {}

    public static function fromRequest(array $validated): self
    {
        return new self($validated['card_uuids'], $validated['changes']);
    }

    public function toArray(): array
    {
        return ['card_uuids' => $this->cardUuids, 'changes' => $this->changes];
    }
}
