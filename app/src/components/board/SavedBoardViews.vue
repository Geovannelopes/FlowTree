<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import AppModal from '@/components/AppModal.vue'
import { api, errorMessage } from '@/lib/api'
import { copyBoardViewSettings, type BoardViewSettings, type SavedBoardView } from '@/lib/boardViews'
import { useToastStore } from '@/stores/toast'
import type { Wrapped } from '@/types'

const props = defineProps<{ projectUuid: string; settings: BoardViewSettings; disabled?: boolean }>()
const emit = defineEmits<{ apply: [settings: BoardViewSettings] }>()
const toast = useToastStore()
const open = ref(false)
const views = ref<SavedBoardView[]>([])
const selectedUuid = ref('')
const selected = computed(() => views.value.find((view) => view.uuid === selectedUuid.value))
const name = ref('')
const loading = ref(false)
const busy = ref(false)
const error = ref('')
const confirmation = ref<'update' | 'delete' | null>(null)
const confirmationError = ref('')
const endpoint = () => `/projects/${props.projectUuid}/views`
let generation = 0
let disposed = false
const isCurrent = (request: number) => !disposed && request === generation
const groupLabels: Record<BoardViewSettings['groupBy'], string> = {
  sprint: 'sprint', assignee: 'responsável', status: 'status', priority: 'prioridade',
}

function summary(view: SavedBoardView) {
  const settings = view.settings
  const filters = Object.values(settings.filters).filter((value) => value.trim()).length
  return `${settings.view === 'table' ? `Tabela por ${groupLabels[settings.groupBy]}` : 'Kanban'}${filters ? ` · ${filters} ${filters === 1 ? 'filtro' : 'filtros'}` : ''}`
}

function sortViews() { views.value.sort((a, b) => a.name.localeCompare(b.name, 'pt-BR')) }

async function load() {
  const request = ++generation
  loading.value = true
  error.value = ''
  try {
    const { data } = await api.get<Wrapped<SavedBoardView[]>>(endpoint())
    if (!isCurrent(request)) return
    views.value = data.data
    sortViews()
    if (!selected.value) selectedUuid.value = ''
  } catch (cause) {
    if (isCurrent(request)) error.value = errorMessage(cause, 'Não foi possível carregar suas visualizações.')
  } finally {
    if (isCurrent(request)) loading.value = false
  }
}

function show() {
  if (props.disabled) return
  open.value = true
  void load()
}

function close() {
  if (busy.value) return
  open.value = false
  confirmation.value = null
  generation++
  loading.value = false
}

async function create() {
  if (busy.value || loading.value || props.disabled || !name.value.trim()) return
  const request = ++generation
  busy.value = true
  error.value = ''
  try {
    const { data } = await api.post<Wrapped<SavedBoardView>>(endpoint(), {
      name: name.value.trim(), settings: copyBoardViewSettings(props.settings),
    })
    if (!isCurrent(request)) return
    views.value.push(data.data)
    sortViews()
    selectedUuid.value = data.data.uuid
    name.value = ''
    toast.success('Visualização salva.')
  } catch (cause) {
    if (isCurrent(request)) error.value = errorMessage(cause, 'Não foi possível salvar a visualização.')
  } finally {
    if (isCurrent(request)) busy.value = false
  }
}

function apply() {
  if (!selected.value || busy.value || loading.value || props.disabled) return
  const settings = copyBoardViewSettings(selected.value.settings)
  close()
  emit('apply', settings)
}

function confirm(action: 'update' | 'delete') {
  if (!selected.value || busy.value || props.disabled) return
  confirmationError.value = ''
  confirmation.value = action
}

async function execute() {
  const target = selected.value
  const action = confirmation.value
  if (!target || !action || busy.value || props.disabled) return
  const request = ++generation
  busy.value = true
  confirmationError.value = ''
  try {
    if (action === 'delete') {
      await api.delete(`${endpoint()}/${target.uuid}`)
      if (!isCurrent(request)) return
      views.value = views.value.filter((view) => view.uuid !== target.uuid)
      selectedUuid.value = ''
      toast.success('Visualização excluída.')
    } else {
      const { data } = await api.put<Wrapped<SavedBoardView>>(`${endpoint()}/${target.uuid}`, {
        name: target.name, settings: copyBoardViewSettings(props.settings),
      })
      if (!isCurrent(request)) return
      views.value = views.value.map((view) => view.uuid === target.uuid ? data.data : view)
      sortViews()
      toast.success('Visualização atualizada.')
    }
    confirmation.value = null
  } catch (cause) {
    if (isCurrent(request)) confirmationError.value = errorMessage(cause, 'Não foi possível alterar a visualização.')
  } finally {
    if (isCurrent(request)) busy.value = false
  }
}

watch(() => props.projectUuid, () => {
  generation++
  open.value = false
  views.value = []
  selectedUuid.value = ''
  name.value = ''
  loading.value = false
  busy.value = false
  confirmation.value = null
})
onBeforeUnmount(() => { disposed = true; generation++ })
</script>

<template>
  <button type="button" class="btn-secondary" :disabled="disabled" aria-haspopup="dialog" @click="show">
    <AppIcon name="board" class="h-4 w-4" /> Visualizações
  </button>

  <AppModal v-if="open" title="Suas visualizações" subtitle="Suas visualizações deste projeto ficam salvas na sua conta." size="lg" @close="close">
    <form class="rounded-lg border border-border bg-surface-2 p-4" @submit.prevent="create">
      <label for="saved-view-name" class="label">Salvar a configuração atual</label>
      <p class="mb-3 text-sm text-muted">Guarde os filtros, a ordenação, a sprint e as opções de visualização do quadro.</p>
      <div class="flex flex-wrap gap-2">
        <input id="saved-view-name" v-model="name" class="input min-w-0 flex-1 basis-48" maxlength="80" placeholder="Ex.: Minhas tarefas urgentes" :disabled="busy || loading || disabled" required />
        <button type="submit" class="btn-primary" :disabled="busy || loading || disabled || !name.trim()">Salvar nova</button>
      </div>
    </form>

    <div v-if="error" class="mt-4 rounded-lg bg-red-100 p-3 text-sm text-red-800 dark:bg-red-900/40 dark:text-red-200" role="alert">
      {{ error }}
      <button type="button" class="ml-2 underline" :disabled="busy || loading" @click="load">Recarregar lista</button>
    </div>
    <p v-if="loading" class="py-6 text-sm text-muted" role="status">Carregando visualizações…</p>
    <fieldset v-else-if="views.length" class="mt-5 space-y-2" :disabled="busy || disabled">
      <legend class="mb-2 text-sm font-semibold text-content">Escolha uma visualização</legend>
      <label v-for="item in views" :key="item.uuid" class="flex min-h-14 cursor-pointer items-center gap-3 rounded-lg border p-3 hover:bg-surface-2" :class="selectedUuid === item.uuid ? 'border-brand-500 bg-brand-50 dark:bg-brand-900/40' : 'border-border'">
        <input v-model="selectedUuid" type="radio" name="saved-board-view" :value="item.uuid" class="h-4 w-4 shrink-0 accent-brand-500" />
        <span class="min-w-0"><span class="block break-words text-sm font-semibold text-content">{{ item.name }}</span><span class="mt-0.5 block text-xs text-muted">{{ summary(item) }}</span></span>
      </label>
    </fieldset>
    <p v-else-if="!error" class="py-6 text-sm text-muted">Você ainda não salvou visualizações para este projeto.</p>

    <div v-if="selected && !loading" class="mt-4 flex flex-wrap gap-2">
      <button type="button" class="btn-secondary" :disabled="busy || disabled" @click="confirm('update')">Atualizar com o quadro atual</button>
      <button type="button" class="btn-ghost text-red-700 dark:text-red-300" :disabled="busy || disabled" @click="confirm('delete')"><AppIcon name="trash" class="h-4 w-4" /> Excluir visualização</button>
    </div>

    <template #footer>
      <button type="button" class="btn-secondary" :disabled="busy" @click="close">Fechar</button>
      <button type="button" class="btn-primary" :disabled="!selected || loading || busy || disabled" @click="apply">Aplicar visualização</button>
    </template>
  </AppModal>

  <AppModal v-if="confirmation && selected" :title="confirmation === 'delete' ? 'Excluir visualização?' : 'Atualizar visualização?'" size="sm" @close="!busy && (confirmation = null)">
    <p class="text-sm text-muted"><strong class="break-words text-content">{{ selected.name }}</strong>{{ confirmation === 'delete' ? ' será removida da sua lista. As tarefas do projeto serão mantidas.' : ' passará a usar os filtros e as opções atuais do quadro.' }}</p>
    <p v-if="confirmationError" class="mt-3 text-sm text-red-700 dark:text-red-300" role="alert">{{ confirmationError }}</p>
    <template #footer>
      <button type="button" class="btn-secondary" :disabled="busy" @click="confirmation = null">Cancelar</button>
      <button type="button" :class="confirmation === 'delete' ? 'btn-danger' : 'btn-primary'" :disabled="busy || disabled" @click="execute">{{ busy ? 'Aguarde…' : confirmation === 'delete' ? 'Excluir' : 'Atualizar' }}</button>
    </template>
  </AppModal>
</template>
