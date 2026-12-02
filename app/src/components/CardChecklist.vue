<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { api, errorMessage } from '@/lib/api'
import { getEcho } from '@/lib/echo'
import type { ChecklistItem, Wrapped } from '@/types'
import AppModal from '@/components/AppModal.vue'

const props = defineProps<{ cardUuid: string; projectUuid: string }>()
const emit = defineEmits<{ changed: [] }>()
const items = ref<ChecklistItem[]>([])
const loading = ref(false)
const busy = ref(false)
const error = ref('')
const newTitle = ref('')
const editingUuid = ref<string | null>(null)
const editingTitle = ref('')
const deleting = ref<ChecklistItem | null>(null)
const completed = computed(() => items.value.filter((item) => item.is_completed).length)
const progress = computed(() => items.value.length ? Math.round(completed.value / items.value.length * 100) : 0)
let requestId = 0
let disposed = false
let pendingReload = false

async function load() {
  if (busy.value) { pendingReload = true; return }
  const request = ++requestId
  const cardUuid = props.cardUuid
  loading.value = true
  error.value = ''
  try {
    const { data } = await api.get<Wrapped<ChecklistItem[]>>(`/cards/${cardUuid}/checklist`)
    if (!disposed && request === requestId && cardUuid === props.cardUuid) items.value = data.data
  } catch (e) {
    if (!disposed && request === requestId) error.value = errorMessage(e, 'Falha ao carregar o checklist.')
  } finally {
    if (!disposed && request === requestId) loading.value = false
  }
}

async function mutate(action: (cardUuid: string, current: () => boolean) => Promise<void>) {
  if (busy.value || loading.value) return
  const cardUuid = props.cardUuid
  requestId++
  busy.value = true
  error.value = ''
  const current = () => !disposed && cardUuid === props.cardUuid
  try {
    await action(cardUuid, current)
    if (current()) emit('changed')
  } catch (e) {
    if (current()) error.value = errorMessage(e, 'Não foi possível salvar o checklist. Tente novamente.')
  } finally {
    if (current()) {
      busy.value = false
      if (pendingReload) { pendingReload = false; void load() }
    }
  }
}

function add() {
  const title = newTitle.value.trim()
  if (!title) return
  void mutate(async (cardUuid, current) => {
    const { data } = await api.post<Wrapped<ChecklistItem>>(`/cards/${cardUuid}/checklist`, { title })
    if (current()) { items.value.push(data.data); newTitle.value = '' }
  })
}

function toggle(item: ChecklistItem, event: Event) {
  // Controlled checkbox: show only the server-confirmed state, including on errors.
  ;(event.target as HTMLInputElement).checked = item.is_completed
  update(item, { is_completed: !item.is_completed })
}

function update(item: ChecklistItem, changes: { title?: string; is_completed?: boolean }) {
  void mutate(async (cardUuid, current) => {
    const { data } = await api.put<Wrapped<ChecklistItem>>(`/cards/${cardUuid}/checklist/${item.uuid}`, changes)
    if (current()) {
      items.value = items.value.map((entry) => entry.uuid === item.uuid ? data.data : entry)
      if (changes.title !== undefined) editingUuid.value = null
    }
  })
}

function move(index: number, direction: -1 | 1) {
  const other = index + direction
  if (other < 0 || other >= items.value.length) return
  const order = [...items.value]
  ;[order[index], order[other]] = [order[other]!, order[index]!]
  void mutate(async (cardUuid, current) => {
    await api.patch(`/cards/${cardUuid}/checklist/reorder`, { item_uuids: order.map((item) => item.uuid) })
    if (current()) items.value = order.map((item, position) => ({ ...item, position }))
  })
}

function remove() {
  const item = deleting.value
  if (!item) return
  void mutate(async (cardUuid, current) => {
    await api.delete(`/cards/${cardUuid}/checklist/${item.uuid}`)
    if (current()) {
      items.value = items.value.filter((entry) => entry.uuid !== item.uuid)
      deleting.value = null
      if (editingUuid.value === item.uuid) editingUuid.value = null
    }
  })
}

watch(() => props.cardUuid, () => {
  requestId++
  items.value = []
  newTitle.value = ''
  editingUuid.value = null
  deleting.value = null
  busy.value = false
  pendingReload = false
  void load()
}, { immediate: true })

watch(() => props.projectUuid, (projectUuid, _, onCleanup) => {
  const channel = getEcho()?.private(`project.${projectUuid}`)
  const onChanged = (event: { card_uuid: string }) => {
    if (event.card_uuid === props.cardUuid) void load()
  }
  channel?.listen('.card.changed', onChanged)
  onCleanup(() => channel?.stopListening('.card.changed', onChanged))
}, { immediate: true })

onBeforeUnmount(() => { disposed = true; requestId++ })
</script>

<template>
  <section aria-label="Checklist da tarefa" class="space-y-4">
    <div>
      <div class="mb-2 flex items-center justify-between gap-3">
        <h3 class="font-semibold text-content">Etapas da tarefa</h3>
        <span class="text-sm text-muted" aria-live="polite">{{ completed }} de {{ items.length }} concluídas</span>
      </div>
      <div role="progressbar" aria-label="Progresso do checklist" :aria-valuenow="progress" aria-valuemin="0" aria-valuemax="100" class="h-2 overflow-hidden rounded-full bg-surface-2">
        <div class="h-full rounded-full bg-brand-500 transition-[width]" :style="{ width: `${progress}%` }" />
      </div>
      <p class="mt-2 text-xs text-muted">As alterações são salvas automaticamente. Concluir as etapas não altera o status da tarefa.</p>
    </div>

    <div v-if="error" role="alert" class="rounded-lg bg-red-100 p-3 text-sm text-red-800 dark:bg-red-900/40 dark:text-red-200">
      <p>{{ error }}</p>
      <button type="button" :disabled="busy || loading" class="mt-2 min-h-9 font-semibold underline" @click="load">Atualizar checklist</button>
    </div>
    <p v-if="loading && !items.length" class="text-sm text-muted">Carregando checklist…</p>
    <p v-else-if="!items.length && !error" class="rounded-xl bg-surface-2 px-4 py-6 text-center text-sm text-muted">Divida a tarefa em pequenas etapas para acompanhar o progresso.</p>

    <fieldset :disabled="busy || loading" class="min-w-0 space-y-3">
      <ul v-if="items.length" class="space-y-2">
        <li v-for="(item, index) in items" :key="item.uuid" class="rounded-xl border border-border p-3">
          <div v-if="editingUuid === item.uuid" class="space-y-2">
            <input v-model="editingTitle" :aria-label="`Editar etapa ${item.title}`" maxlength="255" class="input" @keydown.enter.prevent="editingTitle.trim() && update(item, { title: editingTitle.trim() })" @keydown.esc.stop.prevent="editingUuid = null" />
            <div class="flex justify-end gap-2">
              <button type="button" class="btn-secondary min-h-9" @click="editingUuid = null">Cancelar</button>
              <button type="button" class="btn-primary min-h-9" :disabled="!editingTitle.trim()" @click="update(item, { title: editingTitle.trim() })">Salvar etapa</button>
            </div>
          </div>
          <div v-else class="flex items-start gap-2">
            <label class="flex min-h-9 min-w-0 flex-1 cursor-pointer items-start gap-3 py-1.5">
              <input type="checkbox" :checked="item.is_completed" :aria-label="`Concluir etapa ${item.title}`" class="mt-0.5 h-4 w-4 shrink-0 accent-brand-500" @change="toggle(item, $event)" />
              <span class="break-words text-sm" :class="item.is_completed ? 'text-muted line-through' : 'text-content'">{{ item.title }}</span>
            </label>
            <button type="button" class="btn-ghost min-h-9 px-2 text-xs" :aria-label="`Editar etapa ${item.title}`" @click="editingUuid = item.uuid; editingTitle = item.title">Editar</button>
          </div>
          <div v-if="editingUuid !== item.uuid" class="mt-1 flex items-center justify-end gap-1 border-t border-border pt-1">
            <button type="button" class="btn-ghost min-h-9 px-2 text-xs" :disabled="index === 0" :aria-label="`Mover ${item.title} para cima`" @click="move(index, -1)">↑ Subir</button>
            <button type="button" class="btn-ghost min-h-9 px-2 text-xs" :disabled="index === items.length - 1" :aria-label="`Mover ${item.title} para baixo`" @click="move(index, 1)">↓ Descer</button>
            <button type="button" class="btn-ghost min-h-9 px-2 text-xs text-red-700" :aria-label="`Remover etapa ${item.title}`" @click="deleting = item">Remover</button>
          </div>
        </li>
      </ul>
      <form class="flex flex-col gap-2 sm:flex-row" @submit.prevent="add">
        <input v-model="newTitle" aria-label="Nova etapa do checklist" class="input min-w-0 flex-1" maxlength="255" placeholder="Adicionar uma etapa…" />
        <button type="submit" class="btn-primary shrink-0" :disabled="!newTitle.trim()">Adicionar etapa</button>
      </form>
    </fieldset>
    <p role="status" class="min-h-4 text-xs text-muted">{{ busy ? 'Salvando checklist…' : '' }}</p>
  </section>

  <AppModal v-if="deleting" title="Remover etapa" size="sm" @close="!busy && (deleting = null)">
    <p class="break-words text-sm text-muted">Remover “{{ deleting.title }}” do checklist?</p>
    <p v-if="error" role="alert" class="mt-3 text-sm text-red-700">{{ error }}</p>
    <template #footer>
      <button type="button" class="btn-secondary" :disabled="busy" @click="deleting = null">Cancelar</button>
      <button type="button" class="btn-danger" :disabled="busy" @click="remove">{{ busy ? 'Removendo…' : 'Remover etapa' }}</button>
    </template>
  </AppModal>
</template>
