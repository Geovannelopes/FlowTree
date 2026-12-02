<?php

namespace App\DTOs\Checklist;

class ChecklistItemDTO
{
    public function __construct(public array $values) {}

    public static function fromRequest(array $validated): self
    {
        return new self($validated);
    }

    public function toArray(): array
    {
        return $this->values;
    }
}
