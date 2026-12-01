<?php

namespace App\Http\Requests\BoardView;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BoardViewRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'name' => ['bail', 'required', 'string', 'max:80', 'regex:/\S/u'],
            'settings' => ['bail', 'required', 'array:view,filters,sort,scope,groupBy,visibleFields'],
            'settings.view' => ['bail', 'required', Rule::in(['table', 'kanban'])],
            'settings.sort' => ['bail', 'required', Rule::in(['position', 'title', 'priority', 'due_date', 'assignee'])],
            'settings.scope' => ['bail', 'required', 'string', 'max:80'],
            'settings.groupBy' => ['bail', 'required', Rule::in(['sprint', 'assignee', 'status', 'priority'])],
            'settings.visibleFields' => ['bail', 'present', 'array', 'list', 'max:5'],
            'settings.visibleFields.*' => ['bail', 'required', 'distinct', Rule::in(['assignee', 'status', 'priority', 'due_date', 'flags'])],
            'settings.filters' => ['bail', 'required', 'array:search,assignee,priority,flag,column'],
            'settings.filters.search' => ['bail', 'present', 'nullable', 'string', 'max:255'],
            'settings.filters.assignee' => ['bail', 'present', 'nullable', 'string', 'max:80'],
            'settings.filters.priority' => ['bail', 'present', 'nullable', 'string', Rule::in(['low', 'medium', 'high', 'urgent'])],
            'settings.filters.flag' => ['bail', 'present', 'nullable', 'string', 'max:80'],
            'settings.filters.column' => ['bail', 'present', 'nullable', 'string', 'max:80'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Dê um nome à visualização.',
            'name.max' => 'O nome deve ter até 80 caracteres.',
            'name.regex' => 'Dê um nome à visualização.',
            'settings.required' => 'Informe as opções da visualização.',
            '*.array' => 'As opções da visualização são inválidas.',
            'settings.*.required' => 'Informe todas as opções da visualização.',
            'settings.*.in' => 'Uma opção da visualização é inválida.',
            'settings.visibleFields.*.in' => 'Uma coluna da visualização é inválida.',
            'settings.visibleFields.list' => 'As colunas da visualização devem ser uma lista.',
            'settings.visibleFields.*.distinct' => 'As colunas não podem se repetir.',
            'settings.filters.*.present' => 'Informe todos os filtros da visualização.',
            'settings.filters.*.max' => 'Um filtro excede o tamanho permitido.',
        ];
    }
}
