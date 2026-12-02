<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, shallowRef, watch } from 'vue'
import { api, errorMessage } from '@/lib/api'
import { formatDate } from '@/lib/format'
import { useMetaStore } from '@/stores/meta'
import { useToastStore } from '@/stores/toast'
import type { BoardColumn, Card, Priority, Wrapped } from '@/types'
import type { TableField } from '@/types/board'
import AppIcon from '@/components/AppIcon.vue'
import UserAvatar from '@/components/UserAvatar.vue'
import ChecklistProgress from '@/components/ChecklistProgress.vue'

const props = defineProps<{ card: Card; columns: BoardColumn[]; visibleFields: TableField[]; selected?: boolean; busy?: boolean }>()
const emit = defineEmits<{ open: [card: Card]; updated: [card: Card]; refresh: []; select: [selected: boolean]; duplicate: [card: Card]; saving: [uuid: string, busy: boolean] }>()
const meta = useMetaStore()
const toast = useToastStore()
const current = shallowRef(props.card)
const saving = ref(false)
const disabled = computed(() => saving.value || props.busy === true)
function selectRow(event: Event) {
  const input = event.target as HTMLInputElement
  const selected = input.checked
  input.checked = props.selected === true
  emit('select', selected)
}
onBeforeUnmount(() => { if (saving.value) emit('saving', props.card.uuid, false) })
const editingTitle = ref(false)
const editingFlags = ref(false)
const editingDueDate = ref(false)
const titleDraft = ref(props.card.title)
const flagDraft = ref<string[]>([])
const dueDraft = ref(props.card.due_date ?? '')
const titleInput = ref<HTMLInputElement | null>(null)
const error = ref('')
const announcement = ref('')

// Uma recarga do board não apaga texto ou seleção que ainda está sendo editada.
watch(() => props.card, (card) => {
  if (saving.value) return
  current.value = card
  if (!editingDueDate.value) dueDraft.value = card.due_date ?? ''
  if (!editingTitle.value) titleDraft.value = card.title
})

const column = computed(() => props.columns.find((c) => c.uuid === current.value.board_column_uuid))
const priority = computed(() => meta.priorityMeta(current.value.priority))
const availableAssignees = computed(() => {
  const assignee = current.value.assignee
  return assignee && !meta.assignees.some((u) => u.uuid === assignee.uuid)
    ? [assignee, ...meta.assignees]
    : meta.assignees
})
const availableFlags = computed(() => [
  ...meta.flags,
  ...current.value.flags.filter((flag) => !meta.flags.some((f) => f.uuid === flag.uuid)),
])
const titleId = computed(() => `task-title-${current.value.uuid}`)
const detailsColspan = computed(() => 1 + props.visibleFields.length)
const has = (field: TableField) => props.visibleFields.includes(field)

type CardPatch = Partial<{
  title: string
  board_column_uuid: string
  assignee_uuid: string | null
  priority: Priority
  due_date: string | null
  flag_uuids: string[]
}>

async function update(patch: CardPatch): Promise<boolean> {
  if (disabled.value) return false
  saving.value = true
  emit('saving', current.value.uuid, true)
  error.value = ''
  announcement.value = 'Salvando tarefa…'
  try {
    const { data } = await api.put<Wrapped<Card>>(`/cards/${current.value.uuid}`, patch)
    current.value = data.data
    dueDraft.value = data.data.due_date ?? ''
    emit('updated', data.data)
    announcement.value = 'Alteração salva.'
    return true
  } catch (cause) {
    error.value = errorMessage(cause, 'Não foi possível salvar a tarefa.')
    toast.error(error.value)
    announcement.value = ''
    dueDraft.value = current.value.due_date ?? ''
    emit('refresh')
    return false
  } finally {
    saving.value = false
    emit('saving', current.value.uuid, false)
  }
}

async function changeSelect(event: Event, field: 'assignee_uuid' | 'board_column_uuid' | 'priority') {
  const select = event.target as HTMLSelectElement
  const previous = field === 'assignee_uuid'
    ? current.value.assignee?.uuid ?? ''
    : field === 'board_column_uuid' ? current.value.board_column_uuid : current.value.priority
  const value = select.value
  if (value === previous) return
  const patch: CardPatch = field === 'priority'
    ? { priority: value as Priority }
    : field === 'assignee_uuid' ? { assignee_uuid: value || null } : { board_column_uuid: value }
  if (!await update(patch)) select.value = previous
}

async function editTitle() {
  titleDraft.value = current.value.title
  editingTitle.value = true
  error.value = ''
  await nextTick()
  titleInput.value?.focus()
  titleInput.value?.select()
}

async function saveTitle() {
  const title = titleDraft.value.trim()
  if (!title) {
    error.value = 'O título da tarefa é obrigatório.'
    titleInput.value?.focus()
    return
  }
  if (title === current.value.title || await update({ title })) editingTitle.value = false
}

function cancelTitle() {
  editingTitle.value = false
  titleDraft.value = current.value.title
  error.value = ''
}

function editFlags() {
  flagDraft.value = current.value.flags.map((flag) => flag.uuid)
  editingFlags.value = !editingFlags.value
  error.value = ''
}

async function saveFlags() {
  if (await update({ flag_uuids: flagDraft.value })) editingFlags.value = false
}

async function saveDueDate() {
  const value = dueDraft.value || null
  if (value !== current.value.due_date) await update({ due_date: value })
}

function finishDueDate() {
  editingDueDate.value = false
  if (!saving.value) dueDraft.value = current.value.due_date ?? ''
}

function cellColor(color: string | undefined) {
  return color ? { backgroundColor: `${color}24`, boxShadow: `inset 3px 0 0 ${color}` } : undefined
}
</script>

<template>
  <tr class="task-table-row" :class="{ 'task-selected': selected }" :aria-busy="disabled">
    <td class="task-title-cell">
      <div class="flex items-center gap-1">
        <label class="flex h-9 w-9 shrink-0 items-center justify-center rounded hover:bg-surface-2">
          <input type="checkbox" class="h-4 w-4 accent-brand-500" :checked="selected" :disabled="disabled" :aria-label="`Selecionar tarefa ${current.title}`" @change="selectRow" />
        </label>
        <form v-if="editingTitle" class="flex min-w-0 flex-1 items-center gap-1" @submit.prevent="saveTitle">
          <input
            :id="titleId"
            ref="titleInput"
            v-model="titleDraft"
            class="input min-w-0 flex-1"
            maxlength="255"
            :disabled="disabled"
            :aria-label="`Título da tarefa ${current.title}`"
            @keydown.esc.stop.prevent="cancelTitle"
          />
          <button type="submit" class="cell-icon" :disabled="disabled" aria-label="Salvar título">
            <AppIcon name="check" class="h-4 w-4" />
          </button>
          <button type="button" class="cell-icon" :disabled="disabled" aria-label="Cancelar edição do título" @click="cancelTitle">
            <AppIcon name="close" class="h-4 w-4" />
          </button>
        </form>
        <div v-else class="flex min-w-0 flex-1 items-center gap-1">
          <button type="button" class="task-title-button" :disabled="disabled" @click="emit('open', current)">
            {{ current.title }}
          </button>
          <button type="button" class="cell-icon shrink-0" :disabled="disabled" :aria-label="`Editar título de ${current.title}`" @click="editTitle">
            <AppIcon name="edit" class="h-3.5 w-3.5" />
          </button>
          <button type="button" class="cell-icon shrink-0" :disabled="disabled" :aria-label="`Duplicar tarefa ${current.title}`" title="Duplicar tarefa" @click="emit('duplicate', current)">
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><rect x="8" y="8" width="12" height="12" rx="2" /><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2" /></svg>
          </button>
          <span v-if="current.comments_count" class="inline-flex shrink-0 items-center gap-1 text-xs text-muted" :aria-label="`${current.comments_count} comentários`">
            <AppIcon name="comment" class="h-3.5 w-3.5" />{{ current.comments_count }}
          </span>
        </div>
      </div>
      <span class="sr-only" role="status">{{ announcement }}</span>
      <div v-if="current.checklist_items_count" class="pb-1 pl-10">
        <ChecklistProgress :total="current.checklist_items_count" :completed="current.checklist_completed_count" />
      </div>
    </td>
    <td v-if="has('assignee')" class="task-assignee-cell">
      <div class="flex items-center gap-2">
        <UserAvatar v-if="current.assignee" :name="current.assignee.name" :src="current.assignee.avatar_url" :size="26" />
        <span v-else class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full border border-dashed border-border text-subtle" aria-hidden="true"><AppIcon name="user" class="h-4 w-4" /></span>
        <span class="cell-select-wrap min-w-0 flex-1">
          <select :value="current.assignee?.uuid ?? ''" class="cell-select" :disabled="disabled" :aria-label="`Responsável de ${current.title}`" @change="changeSelect($event, 'assignee_uuid')">
            <option value="">Sem responsável</option>
            <option v-for="user in availableAssignees" :key="user.uuid" :value="user.uuid">{{ user.name }}</option>
          </select>
          <AppIcon name="chevronDown" class="cell-chevron" />
        </span>
      </div>
    </td>
    <td v-if="has('status')" class="task-status-cell" :style="cellColor(column?.color)">
      <span class="cell-select-wrap">
        <select :value="current.board_column_uuid" class="cell-select font-medium" :disabled="disabled" :aria-label="`Status de ${current.title}`" @change="changeSelect($event, 'board_column_uuid')">
          <option v-for="item in columns" :key="item.uuid" :value="item.uuid">{{ item.name }}</option>
        </select>
        <AppIcon name="chevronDown" class="cell-chevron" />
      </span>
    </td>
    <td v-if="has('priority')" class="task-priority-cell" :style="cellColor(priority.color)">
      <span class="cell-select-wrap">
        <select :value="current.priority" class="cell-select font-medium" :disabled="disabled" :aria-label="`Prioridade de ${current.title}`" @change="changeSelect($event, 'priority')">
          <option v-for="item in meta.priorities" :key="item.slug" :value="item.slug">{{ item.name }}</option>
        </select>
        <AppIcon name="chevronDown" class="cell-chevron" />
      </span>
    </td>
    <td v-if="has('due_date')" class="task-date-cell">
      <input
        v-model="dueDraft"
        type="date"
        class="cell-date"
        :class="{ 'text-red-700 dark:text-red-300': current.is_overdue }"
        :disabled="disabled"
        :aria-label="`Prazo de ${current.title}${current.is_overdue ? ' (atrasado)' : ''}`"
        :title="`${current.is_overdue ? 'Atrasado: ' : ''}${formatDate(current.due_date)}`"
        @focus="editingDueDate = true"
        @blur="finishDueDate"
        @change="saveDueDate"
      />
    </td>
    <td v-if="has('flags')" class="task-flags-cell">
      <button type="button" class="flex min-h-9 w-full flex-wrap items-center gap-1.5 rounded px-1 text-left" :disabled="disabled" :aria-label="`Editar etiquetas de ${current.title}`" :aria-expanded="editingFlags" @click="editFlags">
        <span v-for="flag in current.flags" :key="flag.uuid" class="rounded px-2 py-0.5 text-xs text-content" :style="{ backgroundColor: `${flag.color}24` }">{{ flag.name }}</span>
        <span v-if="!current.flags.length" class="text-muted">Adicionar</span>
        <AppIcon name="plus" class="h-3.5 w-3.5 text-muted" />
      </button>
    </td>
  </tr>
  <tr v-if="editingFlags && has('flags')" class="task-flags-editor">
    <td :colspan="detailsColspan">
      <form class="flex flex-wrap items-center gap-3 px-3 py-3" @submit.prevent="saveFlags" @keydown.esc.stop="editingFlags = false">
        <fieldset class="flex min-w-0 flex-1 flex-wrap items-center gap-x-4 gap-y-1" :disabled="disabled">
          <legend class="mb-1 text-sm font-medium text-content">Etiquetas de “{{ current.title }}”</legend>
          <label v-for="flag in availableFlags" :key="flag.uuid" class="flex min-h-9 items-center gap-2 text-sm text-content">
            <input v-model="flagDraft" type="checkbox" :value="flag.uuid" class="h-4 w-4 accent-brand-500" />
            <span class="h-2 w-2 rounded-full" :style="{ backgroundColor: flag.color }" aria-hidden="true" />
            {{ flag.name }}
          </label>
          <span v-if="!availableFlags.length" class="text-sm text-muted">Nenhuma etiqueta cadastrada.</span>
        </fieldset>
        <button type="button" class="btn-secondary" :disabled="disabled" @click="editingFlags = false">Cancelar</button>
        <button type="submit" class="btn-primary" :disabled="disabled">{{ saving ? 'Salvando…' : 'Salvar etiquetas' }}</button>
      </form>
    </td>
  </tr>
  <tr v-if="error" class="task-row-error">
    <td :colspan="detailsColspan"><p role="alert" class="px-3 py-2 text-sm text-red-700 dark:text-red-300">{{ error }}</p></td>
  </tr>
</template>

<style scoped>
.task-table-row > td { border: 1px solid var(--color-border); padding: 4px 9px; background-clip: padding-box; vertical-align: middle; }
.task-table-row:hover > td { background-color: color-mix(in srgb, var(--color-surface-2) 48%, transparent); }
.task-table-row.task-selected > .task-title-cell { background-color: var(--color-surface-2); box-shadow: inset 3px 0 0 var(--color-brand-500); }
.task-title-cell { position: relative; min-width: 300px; width: 34%; }
.task-title-button { min-height: 36px; flex: 1; min-width: 0; text-align: left; overflow-wrap: anywhere; border-radius: 4px; padding: 3px 2px; color: var(--color-content); }
.task-title-button:hover { color: var(--color-brand-500); text-decoration: underline; text-underline-offset: 3px; }
.cell-icon { display: inline-flex; min-width: 36px; min-height: 36px; align-items: center; justify-content: center; border-radius: 5px; color: var(--color-muted); }
.cell-icon:hover { background: var(--color-surface-2); color: var(--color-content); }
.cell-icon:disabled, .task-table-row button:disabled { opacity: .55; }
.task-assignee-cell { min-width: 180px; }
.task-status-cell { min-width: 165px; }
.task-priority-cell { min-width: 125px; }
.task-date-cell { min-width: 155px; }
.task-flags-cell { min-width: 180px; }
.cell-select-wrap { display: flex; align-items: center; position: relative; width: 100%; }
.cell-select { width: 100%; min-height: 36px; appearance: none; padding: 5px 24px 5px 3px; border: 0; border-radius: 4px; background: transparent; color: var(--color-content); font: inherit; cursor: pointer; text-overflow: ellipsis; }
.cell-select:disabled { opacity: .6; cursor: wait; }
.cell-select option { background: var(--color-surface); color: var(--color-content); }
.cell-chevron { width: 14px; height: 14px; position: absolute; right: 3px; pointer-events: none; color: var(--color-muted); }
.cell-date { width: 100%; min-height: 36px; padding: 4px 2px; border: 0; border-radius: 4px; background: transparent; font: inherit; }
.task-flags-editor > td { border: 1px solid var(--color-border); background: var(--color-surface-2); }
.task-row-error > td { border: 1px solid var(--color-border); background: var(--color-surface); }
@media (pointer: coarse) { .cell-select, .cell-date, .cell-icon, .task-title-button { min-height: 44px; } .cell-select, .cell-date { font-size: 16px; } }
</style>
