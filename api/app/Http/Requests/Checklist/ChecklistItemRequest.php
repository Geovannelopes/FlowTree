<?php

namespace App\Http\Requests\Checklist;

use Illuminate\Foundation\Http\FormRequest;

class ChecklistItemRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'title' => ['bail', $this->isMethod('post') ? 'required' : 'sometimes', 'required', 'string', 'max:255'],
            'is_completed' => ['bail', 'sometimes', 'boolean', ...($this->isMethod('post') ? ['prohibited'] : [])],
        ];
    }

    public function messages(): array
    {
        return ['title.required' => 'Informe o texto da etapa.', 'title.string' => 'O texto da etapa deve ser um texto.',
            'title.max' => 'A etapa deve ter até 255 caracteres.', 'is_completed.boolean' => 'Informe uma conclusão válida.',
            'is_completed.prohibited' => 'Novas etapas começam pendentes.'];
    }
}
