<?php

namespace App\DTOs\BoardView;

class BoardViewDTO
{
    public function __construct(public string $name, public array $settings) {}

    public static function fromRequest(array $validated): self
    {
        $settings = $validated['settings'];
        foreach ($settings['filters'] as $key => $value) {
            $settings['filters'][$key] = $value ?? '';
        }
        return new self(trim($validated['name']), $settings);
    }

    public function toArray(): array
    {
        return ['name' => $this->name, 'settings' => $this->settings];
    }
}
