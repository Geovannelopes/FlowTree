<?php

namespace App\DTOs\MyTask;

class MyTaskFilterDTO
{
    public function __construct(public string $bucket = 'all', public ?string $search = null,
        public ?string $projectUuid = null, public ?string $priority = null, public int $perPage = 25) {}

    public static function fromRequest(array $validated): self
    {
        return new self($validated['bucket'] ?? 'all', $validated['search'] ?? null,
            $validated['project_uuid'] ?? null, $validated['priority'] ?? null, (int) ($validated['per_page'] ?? 25));
    }

    public function toArray(): array
    {
        return ['bucket' => $this->bucket, 'search' => $this->search, 'project_uuid' => $this->projectUuid,
            'priority' => $this->priority, 'per_page' => $this->perPage];
    }
}
