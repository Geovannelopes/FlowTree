<?php

namespace App\Http\Requests\Card;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CardBulkUpdateRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'card_uuids' => ['bail', 'required', 'array', 'list', 'min:1', 'max:100'],
            'card_uuids.*' => ['bail', 'required', 'uuid', 'distinct'],
            'changes' => ['bail', 'required', 'array:assignee_uuid,board_column_uuid,priority', 'min:1'],
            'changes.assignee_uuid' => ['bail', 'sometimes', 'nullable', 'uuid', Rule::exists('users', 'uuid')->where('is_active', true)],
            'changes.board_column_uuid' => ['bail', 'sometimes', 'required', 'uuid', Rule::exists('board_columns', 'uuid')],
            'changes.priority' => ['bail', 'sometimes', 'required', 'string', Rule::exists('priorities', 'slug')],
        ];
    }

    public function messages(): array
    {
        return [
            'card_uuids.required' => 'Selecione ao menos uma tarefa.',
            'card_uuids.array' => 'A seleção de tarefas deve ser uma lista.',
            'card_uuids.list' => 'A seleção de tarefas deve ser uma lista.',
            'card_uuids.min' => 'Selecione ao menos uma tarefa.',
            'card_uuids.max' => 'Selecione no máximo 100 tarefas por vez.',
            'card_uuids.*.uuid' => 'Uma tarefa selecionada é inválida.',
            'card_uuids.*.distinct' => 'A seleção contém tarefas repetidas.',
            'changes.required' => 'Informe ao menos uma alteração.',
            'changes.array' => 'Altere apenas responsável, status ou prioridade.',
            'changes.min' => 'Informe ao menos uma alteração.',
            'changes.assignee_uuid.exists' => 'Selecione um responsável ativo.',
            'changes.assignee_uuid.uuid' => 'O responsável é inválido.',
            'changes.board_column_uuid.required' => 'O status é obrigatório.',
            'changes.board_column_uuid.uuid' => 'O status é inválido.',
            'changes.board_column_uuid.exists' => 'O status é inválido.',
            'changes.priority.required' => 'A prioridade é obrigatória.',
            'changes.priority.exists' => 'A prioridade é inválida.',
        ];
    }
}
