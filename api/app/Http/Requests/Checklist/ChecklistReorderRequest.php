<?php

namespace App\Http\Requests\Checklist;

use Illuminate\Foundation\Http\FormRequest;

class ChecklistReorderRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return ['item_uuids' => ['bail', 'present', 'array', 'list', 'max:200'],
            'item_uuids.*' => ['bail', 'required', 'uuid', 'distinct']];
    }

    public function messages(): array
    {
        return ['item_uuids.present' => 'Informe todas as etapas na ordem desejada.',
            'item_uuids.array' => 'A ordem deve ser uma lista.', 'item_uuids.list' => 'A ordem deve ser uma lista.',
            'item_uuids.max' => 'O checklist aceita até 200 etapas.', 'item_uuids.*.uuid' => 'Etapa inválida.',
            'item_uuids.*.required' => 'Informe a etapa.', 'item_uuids.*.distinct' => 'Não repita uma etapa.'];
    }
}
