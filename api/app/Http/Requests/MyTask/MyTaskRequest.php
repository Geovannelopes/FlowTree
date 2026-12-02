<?php

namespace App\Http\Requests\MyTask;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MyTaskRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'bucket' => ['bail', 'sometimes', Rule::in(['all', 'overdue', 'today', 'upcoming', 'no_date', 'completed'])],
            'search' => ['bail', 'nullable', 'string', 'max:255'],
            'project_uuid' => ['bail', 'nullable', 'uuid'],
            'priority' => ['bail', 'nullable', Rule::in(['low', 'medium', 'high', 'urgent'])],
            'per_page' => ['bail', 'sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['bail', 'sometimes', 'integer', 'min:1'],
            'assignee_uuid' => ['bail', 'prohibited'],
        ];
    }

    public function messages(): array
    {
        return ['bucket.in' => 'Escolha um período válido.', 'search.string' => 'A busca deve ser um texto.',
            'search.max' => 'A busca deve ter até 255 caracteres.', 'project_uuid.uuid' => 'Projeto inválido.',
            'priority.in' => 'Prioridade inválida.', 'per_page.integer' => 'Informe uma quantidade válida.',
            'per_page.min' => 'Informe pelo menos uma tarefa por página.', 'per_page.max' => 'O limite é 100 tarefas por página.',
            'page.integer' => 'Página inválida.', 'page.min' => 'A primeira página é 1.',
            'assignee_uuid.prohibited' => 'Esta página mostra apenas as suas tarefas.'];
    }
}
