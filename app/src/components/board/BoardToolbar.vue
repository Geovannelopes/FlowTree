<script setup lang="ts">
import { computed, ref } from 'vue'
import type { BoardColumn, Sprint } from '@/types'
import type { BoardFilters, BoardSort } from '@/lib/board'
import type { BoardGroupBy, TableField } from '@/types/board'
import { useMetaStore } from '@/stores/meta'
import AppIcon from '@/components/AppIcon.vue'
import AppSelect, { type SelectOption } from '@/components/AppSelect.vue'

const props = defineProps<{
  filters: BoardFilters
  sort: BoardSort
  scope: string
  sprints: Sprint[]
  columns: BoardColumn[]
  visibleFields: TableField[]
  view: 'table' | 'kanban' | 'metrics'
  filtered: boolean
  canCreate: boolean
  refreshing: boolean
  groupBy: BoardGroupBy
  disabled?: boolean
}>()
const emit = defineEmits<{
  'update:filters': [value: BoardFilters]
  'update:sort': [value: BoardSort]
  'update:scope': [value: string]
  'update:visibleFields': [value: TableField[]]
  'update:groupBy': [value: BoardGroupBy]
  create: []
  clear: []
  refresh: []
}>()
const meta = useMetaStore()
const filtersOpen = ref(false)
const groups: SelectOption[] = [
  { value: 'sprint', label: 'Agrupar: sprint' }, { value: 'assignee', label: 'Agrupar: responsável' },
  { value: 'status', label: 'Agrupar: status' }, { value: 'priority', label: 'Agrupar: prioridade' },
]
const fields: { value: TableField; label: string }[] = [
  { value: 'assignee', label: 'Responsável' }, { value: 'status', label: 'Status' },
  { value: 'priority', label: 'Prioridade' }, { value: 'due_date', label: 'Prazo' }, { value: 'flags', label: 'Etiquetas' },
]
const scopes = computed<SelectOption[]>(() => [
  { value: 'all', label: 'Todas as sprints' }, { value: 'active', label: 'Sprint ativa' },
  { value: 'backlog', label: 'Backlog' }, ...props.sprints.map((s) => ({ value: s.uuid, label: s.name })),
])
const assignees = computed<SelectOption[]>(() => [
  { value: '', label: 'Responsável: todos' }, { value: 'none', label: 'Sem responsável' },
  ...meta.assignees.map((u) => ({ value: u.uuid, label: u.name })),
])
const statuses = computed<SelectOption[]>(() => [{ value: '', label: 'Status: todos' }, ...props.columns.map((c) => ({ value: c.uuid, label: c.name }))])
const priorities = computed<SelectOption[]>(() => [{ value: '', label: 'Prioridade: todas' }, ...meta.priorities.map((p) => ({ value: p.slug, label: p.name }))])
const flags = computed<SelectOption[]>(() => [{ value: '', label: 'Etiquetas: todas' }, ...meta.flags.map((f) => ({ value: f.uuid, label: f.name }))])
const sorts: SelectOption[] = [
  { value: 'position', label: 'Ordem do quadro' }, { value: 'title', label: 'Título: A–Z' },
  { value: 'priority', label: 'Maior prioridade' }, { value: 'due_date', label: 'Prazo mais próximo' },
  { value: 'assignee', label: 'Responsável: A–Z' },
]
function filter(field: keyof BoardFilters, value: string) { emit('update:filters', { ...props.filters, [field]: value }) }
function toggleField(field: TableField) {
  emit('update:visibleFields', props.visibleFields.includes(field) ? props.visibleFields.filter((f) => f !== field) : [...props.visibleFields, field])
}
</script>

<template>
  <fieldset :disabled="disabled" class="board-toolbar min-w-0 shrink-0 space-y-3 border-b border-border py-3">
    <div class="flex flex-wrap items-center gap-2">
      <button v-if="view !== 'metrics'" class="btn-primary" :disabled="!canCreate" @click="emit('create')">
        <AppIcon name="plus" class="h-4 w-4" /> Nova tarefa
      </button>
      <label v-if="view !== 'metrics'" class="relative min-w-40 flex-1 sm:max-w-64">
        <AppIcon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" />
        <input :value="filters.search" type="search" class="input pl-9" placeholder="Buscar tarefas…" aria-label="Buscar tarefas" @input="filter('search', ($event.target as HTMLInputElement).value)" />
      </label>
      <div class="w-40 sm:w-44"><AppSelect :model-value="scope" :options="scopes" aria-label="Filtrar sprint" @update:model-value="emit('update:scope', String($event))" /></div>
      <template v-if="view !== 'metrics'">
        <div class="hidden w-48 sm:block"><AppSelect :model-value="sort" :options="sorts" aria-label="Ordenar tarefas" @update:model-value="emit('update:sort', $event as BoardSort)" /></div>
        <details v-if="view === 'table'" class="relative hidden sm:block">
          <summary class="btn-secondary list-none"><AppIcon name="columns" class="h-4 w-4" /> Colunas</summary>
          <div class="absolute right-0 top-full z-30 mt-2 w-52 rounded-lg border border-border bg-surface p-2 shadow-lg">
            <label v-for="field in fields" :key="field.value" class="flex min-h-9 cursor-pointer items-center gap-3 rounded px-2 py-1.5 text-sm hover:bg-surface-2">
              <input type="checkbox" :checked="visibleFields.includes(field.value)" class="h-4 w-4 accent-brand-500" @change="toggleField(field.value)" /> {{ field.label }}
            </label>
          </div>
        </details>
      </template>
      <button v-if="view !== 'metrics'" class="btn-secondary sm:hidden" :aria-expanded="filtersOpen" aria-controls="board-filter-panel" @click="filtersOpen = !filtersOpen"><AppIcon name="filter" class="h-4 w-4" /> Filtros{{ filtered ? ' •' : '' }}</button>
      <button class="btn-ghost ml-auto px-2 sm:px-3" :disabled="refreshing" aria-label="Atualizar quadro" @click="emit('refresh')">
        <AppIcon name="rotate" class="h-4 w-4" :class="{ 'animate-spin': refreshing }" />
      </button>
    </div>
    <div v-if="view !== 'metrics'" id="board-filter-panel" class="max-h-48 flex-wrap items-center gap-2 overflow-y-auto sm:flex sm:max-h-none sm:overflow-visible" :class="filtersOpen ? 'flex' : 'hidden'">
      <div v-if="view === 'table'" class="w-full sm:w-44"><AppSelect :model-value="groupBy" :options="groups" aria-label="Agrupar tarefas" @update:model-value="emit('update:groupBy', $event as BoardGroupBy)" /></div>
      <slot name="views" />
      <div class="w-full sm:w-40"><AppSelect :model-value="filters.assignee" :options="assignees" aria-label="Filtrar por responsável" @update:model-value="filter('assignee', String($event))" /></div>
      <div class="w-full sm:w-36"><AppSelect :model-value="filters.column" :options="statuses" aria-label="Filtrar por status" @update:model-value="filter('column', String($event))" /></div>
      <div class="w-full sm:w-36"><AppSelect :model-value="filters.priority" :options="priorities" aria-label="Filtrar por prioridade" @update:model-value="filter('priority', String($event))" /></div>
      <div class="w-full sm:w-36"><AppSelect :model-value="filters.flag" :options="flags" aria-label="Filtrar por etiqueta" @update:model-value="filter('flag', String($event))" /></div>
      <div class="w-full sm:hidden"><AppSelect :model-value="sort" :options="sorts" aria-label="Ordenar tarefas no celular" @update:model-value="emit('update:sort', $event as BoardSort)" /></div>
      <fieldset v-if="view === 'table'" class="flex w-full flex-wrap gap-x-3 gap-y-1 sm:hidden"><legend class="mb-1 text-sm text-muted">Colunas visíveis</legend><label v-for="field in fields" :key="field.value" class="flex min-h-9 items-center gap-2 text-sm"><input type="checkbox" :checked="visibleFields.includes(field.value)" class="h-4 w-4 accent-brand-500" @change="toggleField(field.value)" />{{ field.label }}</label></fieldset>
      <button v-if="filtered || sort !== 'position'" class="btn-ghost px-2" @click="emit('clear')"><AppIcon name="close" class="h-4 w-4" /> Limpar filtros</button>
      <button class="btn-primary sm:hidden" @click="filtersOpen = false">Ver tarefas</button>
    </div>
  </fieldset>
</template>
