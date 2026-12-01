<script setup lang="ts">
import { computed, ref } from 'vue'
import { formatDate } from '@/lib/format'
import type { BoardColumn, Card, SprintStatus } from '@/types'
import type { BoardGroupBy, TableField, TableLane } from '@/types/board'
import AppIcon from '@/components/AppIcon.vue'
import CardTableRow from '@/components/board/CardTableRow.vue'

const props = defineProps<{ lanes: TableLane[]; columns: BoardColumn[]; visibleFields: TableField[]; selectedUuids: string[]; busy?: boolean; groupBy: BoardGroupBy }>()
const emit = defineEmits<{ open: [card: Card]; create: [sprintUuid: string | null]; updated: [card: Card]; refresh: []; select: [uuids: string[], selected: boolean]; duplicate: [card: Card]; saving: [uuid: string, busy: boolean] }>()
const collapsed = ref(new Set<string>())
function selectLane(lane: TableLane, event: Event) {
  const input = event.target as HTMLInputElement
  const selected = input.checked
  input.checked = lane.cards.length > 0 && selectedCount(lane) === lane.cards.length
  input.indeterminate = selectedCount(lane) > 0 && selectedCount(lane) < lane.cards.length
  emit('select', lane.cards.map(card => card.uuid), selected)
}
const selected = computed(() => new Set(props.selectedUuids))
const savingRows = ref(new Set<string>())
const doneColumns = computed(() => new Set(props.columns.filter((column) => column.is_done).map((column) => column.uuid)))
const fieldLabels: Record<TableField, string> = { assignee: 'Responsável', status: 'Status', priority: 'Prioridade', due_date: 'Prazo', flags: 'Etiquetas' }
const fieldOrder: TableField[] = ['assignee', 'status', 'priority', 'due_date', 'flags']
const fields = computed(() => fieldOrder.filter((field) => props.visibleFields.includes(field)))
const sprintLabels: Record<SprintStatus, string> = { planned: 'Planejada', active: 'Ativa', completed: 'Concluída' }
const laneLabel = (lane: TableLane) => lane.label ?? lane.sprint?.name ?? 'Backlog'
const selectedCount = (lane: TableLane) => lane.cards.filter((card) => selected.value.has(card.uuid)).length
function onSaving(uuid: string, busy: boolean) {
  const next = new Set(savingRows.value)
  if (busy) next.add(uuid)
  else next.delete(uuid)
  savingRows.value = next
  emit('saving', uuid, busy)
}

function toggle(key: string) {
  const next = new Set(collapsed.value)
  if (next.has(key)) next.delete(key)
  else next.add(key)
  collapsed.value = next
}
function doneCount(lane: TableLane) { return lane.cards.filter((card) => doneColumns.value.has(card.board_column_uuid)).length }
function overdueCount(lane: TableLane) { return lane.cards.filter((card) => card.is_overdue).length }
function distribution(lane: TableLane) {
  return props.columns.map((column) => ({ ...column, count: lane.cards.filter((card) => card.board_column_uuid === column.uuid).length })).filter((column) => column.count > 0)
}
</script>

<template>
  <div class="sprint-table-view space-y-7">
    <p v-if="!lanes.length" class="py-8 text-center text-sm text-muted">Nenhum grupo com tarefas neste filtro.</p>
    <section v-for="lane in lanes" :key="lane.key" class="sprint-table-group" :aria-label="laneLabel(lane)">
      <div class="mb-2 flex flex-wrap items-center gap-x-3 gap-y-1">
        <button
          type="button"
          class="flex min-h-9 min-w-0 items-center gap-2 rounded pr-2 text-left"
          :aria-expanded="!collapsed.has(lane.key)"
          :aria-controls="`table-lane-${lane.key}`"
          @click="toggle(lane.key)"
        >
          <AppIcon name="chevronDown" class="h-4 w-4 shrink-0 text-muted transition-transform" :class="{ '-rotate-90': collapsed.has(lane.key) }" />
          <span v-if="lane.color" class="h-2.5 w-2.5 shrink-0 rounded-full" :style="{ backgroundColor: lane.color }" aria-hidden="true" />
          <h2 class="break-words text-base font-semibold text-content">{{ laneLabel(lane) }}</h2>
        </button>
        <span v-if="lane.sprint" class="rounded px-2 py-1 text-xs font-medium" :class="lane.sprint.status === 'active' ? 'bg-brand-100 text-brand-700 dark:bg-brand-900 dark:text-brand-100' : 'bg-surface-2 text-muted'">{{ sprintLabels[lane.sprint.status] }}</span>
        <span class="text-xs text-muted">{{ lane.cards.length }} {{ lane.cards.length === 1 ? 'tarefa' : 'tarefas' }}</span>
        <span v-if="lane.sprint?.starts_at || lane.sprint?.ends_at" class="ml-auto text-xs text-muted">{{ formatDate(lane.sprint.starts_at) }} – {{ formatDate(lane.sprint.ends_at) }}</span>
      </div>
      <p v-if="lane.sprint?.goal && !collapsed.has(lane.key)" class="mb-2 pl-6 text-sm text-muted">{{ lane.sprint.goal }}</p>
      <div v-show="!collapsed.has(lane.key)" :id="`table-lane-${lane.key}`">
        <div class="sprint-table-scroll" :class="{ 'completed-table': lane.sprint?.status === 'completed' }" :style="lane.color ? { borderLeftColor: lane.color } : undefined">
          <table class="sprint-table" :aria-label="`Tarefas de ${laneLabel(lane)}`">
            <thead>
              <tr>
                <th scope="col" class="task-heading"><label class="flex min-h-9 items-center gap-2"><span class="flex h-9 w-9 shrink-0 items-center justify-center"><input type="checkbox" class="h-4 w-4 accent-brand-500" :checked="lane.cards.length > 0 && selectedCount(lane) === lane.cards.length" :indeterminate="selectedCount(lane) > 0 && selectedCount(lane) < lane.cards.length" :disabled="busy || savingRows.size > 0 || !lane.cards.length" :aria-label="`Selecionar tarefas visíveis de ${laneLabel(lane)}`" @change="selectLane(lane, $event)" /></span>Tarefa</label></th>
                <th v-for="field in fields" :key="field" scope="col">{{ fieldLabels[field] }}</th>
              </tr>
            </thead>
            <tbody>
              <CardTableRow
                v-for="card in lane.cards"
                :key="card.uuid"
                :card="card"
                :columns="columns"
                :visible-fields="fields"
                :selected="selected.has(card.uuid)"
                :busy="busy"
                @open="emit('open', $event)"
                @updated="emit('updated', $event)"
                @refresh="emit('refresh')"
                @select="emit('select', [card.uuid], $event)"
                @duplicate="emit('duplicate', $event)"
                @saving="onSaving"
              />
              <tr v-if="!lane.cards.length">
                <td :colspan="1 + fields.length" class="px-4 py-5 text-sm text-muted">Nenhuma tarefa para mostrar neste grupo.</td>
              </tr>
              <tr v-if="groupBy === 'sprint' && lane.sprint?.status !== 'completed'">
                <td :colspan="1 + fields.length" class="border border-border">
                  <button type="button" class="flex min-h-10 w-full items-center gap-2 px-4 py-2 text-left text-sm text-muted hover:bg-surface-2 hover:text-content" :disabled="busy || !columns.length" :aria-label="`Nova tarefa em ${laneLabel(lane)}`" @click="emit('create', lane.sprint?.uuid ?? null)">
                    <AppIcon name="plus" class="h-4 w-4" />Adicionar tarefa
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div v-if="lane.cards.length" class="mt-2 flex flex-wrap items-center justify-end gap-x-4 gap-y-2 text-xs text-muted">
          <div class="flex h-2 w-28 overflow-hidden rounded-sm" role="img" :aria-label="distribution(lane).map((item) => `${item.name}: ${item.count}`).join(', ')">
            <span v-for="item in distribution(lane)" :key="item.uuid" class="h-full" :style="{ width: `${item.count / lane.cards.length * 100}%`, backgroundColor: item.color }" :title="`${item.name}: ${item.count}`" />
          </div>
          <span>{{ doneCount(lane) }} de {{ lane.cards.length }} concluídas</span>
          <span v-if="overdueCount(lane)" class="text-red-700 dark:text-red-300">{{ overdueCount(lane) }} {{ overdueCount(lane) === 1 ? 'atrasada' : 'atrasadas' }}</span>
        </div>
      </div>
    </section>
  </div>
</template>

<style scoped>
.sprint-table-scroll { overflow-x: auto; border-left: 3px solid var(--color-brand-500); border-radius: 4px 0 0 4px; }
.sprint-table-scroll.completed-table { border-left-color: var(--color-subtle); }
.sprint-table { border-collapse: collapse; width: 100%; background: var(--color-surface); color: var(--color-content); font-size: 14px; }
.sprint-table th { background: var(--color-surface-2); color: var(--color-muted); font-size: 13px; font-weight: 500; padding: 9px 12px; text-align: left; border: 1px solid var(--color-border); white-space: nowrap; }
.sprint-table th:first-child { min-width: 300px; width: 34%; }
.sprint-table th.task-heading { padding: 2px 9px; }
</style>
