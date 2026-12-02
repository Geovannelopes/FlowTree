<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import draggable from 'vuedraggable'
import { isAxiosError } from 'axios'
import { api, errorMessage } from '@/lib/api'
import { getEcho, initEcho } from '@/lib/echo'
import { useMetaStore } from '@/stores/meta'
import { useToastStore } from '@/stores/toast'
import { useAuthStore } from '@/stores/auth'
import { hasCardFilters, selectBoardCards, type BoardFilters, type BoardSort } from '@/lib/board'
import type { BoardGroupBy, TableField, TableLane } from '@/types/board'
import { groupTableLanes } from '@/lib/boardGroups'
import type { BoardViewSettings } from '@/lib/boardViews'
import type { BoardColumn, BoardResponse, Card, PresenceMember, Priority, Project, Sprint, SprintStatus, Wrapped } from '@/types'
import AppIcon from '@/components/AppIcon.vue'
import BoardToolbar from '@/components/board/BoardToolbar.vue'
import SavedBoardViews from '@/components/board/SavedBoardViews.vue'
import BulkEditModal, { type BulkCardChanges } from '@/components/board/BulkEditModal.vue'
import AppModal from '@/components/AppModal.vue'
import SprintTableView from '@/components/board/SprintTableView.vue'
import CardCard from '@/components/CardCard.vue'
import CardModal from '@/components/CardModal.vue'
import ColumnModal from '@/components/ColumnModal.vue'
import SprintManagerModal from '@/components/SprintManagerModal.vue'
import MetricsModal from '@/components/MetricsModal.vue'
import PresenceAvatars from '@/components/PresenceAvatars.vue'
import ConfirmDialog from '@/components/ConfirmDialog.vue'

const route = useRoute()
const router = useRouter()
const meta = useMetaStore()
const toast = useToastStore()
const auth = useAuthStore()

const projectUuid = String(route.params.uuid)
const LANES_KEY = `flowtree_board_lanes_${auth.user?.uuid}_${projectUuid}`
const VIEW_KEY = `flowtree_board_view_${auth.user?.uuid}_${projectUuid}`
type ViewMode = 'table' | 'kanban' | 'metrics'
const tableFields: TableField[] = ['assignee', 'status', 'priority', 'due_date', 'flags']
function savedPreferences(): { view: ViewMode; fields: TableField[]; sort: BoardSort; groupBy: BoardGroupBy } {
  try {
    const saved = JSON.parse(localStorage.getItem(VIEW_KEY) ?? '{}')
    return {
      view: ['table', 'kanban', 'metrics'].includes(saved.view) ? saved.view : 'table',
      fields: Array.isArray(saved.fields) ? tableFields.filter((f) => saved.fields.includes(f)) : [...tableFields],
      sort: ['position', 'title', 'priority', 'due_date', 'assignee'].includes(saved.sort) ? saved.sort : 'position',
      groupBy: ['sprint', 'assignee', 'status', 'priority'].includes(saved.groupBy) ? saved.groupBy : 'sprint',
    }
  } catch { return { view: 'table', fields: [...tableFields], sort: 'position', groupBy: 'sprint' } }
}
const preferences = savedPreferences()
const view = ref<ViewMode>(preferences.view)
const visibleFields = ref<TableField[]>(preferences.fields)
const sort = ref<BoardSort>(preferences.sort)
const groupBy = ref<BoardGroupBy>(preferences.groupBy)
const scope = ref('all')
watch([view, visibleFields, sort, groupBy], () => {
  try { localStorage.setItem(VIEW_KEY, JSON.stringify({ view: view.value, fields: visibleFields.value, sort: sort.value, groupBy: groupBy.value })) } catch { /* Preferências locais são opcionais. */ }
}, { deep: true })

const project = ref<Project | null>(null)
const columns = ref<BoardColumn[]>([])
const sprints = ref<Sprint[]>([])
const loading = ref(true)
const error = ref('')
const refreshing = ref(false)
const metricsRevision = ref(0)

const activeSprint = computed(() => sprints.value.find((s) => s.status === 'active') ?? null)

// --- Raias (visão empilhada, como no Gestão IC) ---
// Cada raia = uma sprint (ou o Backlog) com uma célula por coluna. `group`
// separa as sprints em andamento (ativa/planejadas) do Backlog e das concluídas,
// que ficam numa seção recolhível no fim.
interface Lane {
  key: string
  sprint: Sprint | null
  group: 'open' | 'backlog' | 'completed'
  cells: Record<string, Card[]>
}
const lanes = ref<Lane[]>([])

function makeLane(sprint: Sprint | null, group: Lane['group']): Lane {
  const sprintUuid = sprint?.uuid ?? null
  const cells: Record<string, Card[]> = {}
  for (const col of columns.value) {
    cells[col.uuid] = (col.cards ?? []).filter((c) => (c.sprint_uuid ?? null) === sprintUuid)
  }
  return { key: sprint ? sprint.uuid : 'backlog', sprint, group, cells }
}

function buildLanes() {
  const byPosition = (a: Sprint, b: Sprint) => a.position - b.position
  const open = sprints.value.filter((s) => s.status !== 'completed').sort(byPosition)
  const completed = sprints.value.filter((s) => s.status === 'completed').sort(byPosition)
  lanes.value = [
    ...open.map((s) => makeLane(s, 'open')),
    makeLane(null, 'backlog'),
    ...completed.map((s) => makeLane(s, 'completed')),
  ]
}

const scopedLanes = computed(() => lanes.value.filter((lane) => {
  if (scope.value === 'active') return lane.sprint?.uuid === activeSprint.value?.uuid && lane.sprint !== null
  return scope.value === 'all' || lane.key === scope.value
}))
const completedCount = computed(() => scopedLanes.value.filter((l) => l.group === 'completed').length)
const isFirstCompleted = (index: number) =>
  scopedLanes.value[index].group === 'completed' && (index === 0 || scopedLanes.value[index - 1].group !== 'completed')

// Raias recolhidas (lembradas por projeto) + seção de concluídas recolhida por padrão.
function savedCollapsed(): string[] {
  try { const value: unknown = JSON.parse(localStorage.getItem(LANES_KEY) ?? '[]'); return Array.isArray(value) ? value.filter((item): item is string => typeof item === 'string') : [] } catch { return [] }
}
const collapsed = ref<Set<string>>(new Set(savedCollapsed()))
const completedCollapsed = ref(true)

function toggleLane(key: string) {
  const set = new Set(collapsed.value)
  set.has(key) ? set.delete(key) : set.add(key)
  collapsed.value = set
  try { localStorage.setItem(LANES_KEY, JSON.stringify([...set])) } catch { /* O quadro segue utilizável sem armazenamento local. */ }
}

function laneCount(lane: Lane): number {
  return columns.value.reduce((n, c) => n + (lane.cells[c.uuid]?.length ?? 0), 0)
}
function laneDone(lane: Lane): number {
  return columns.value.filter((c) => c.is_done).reduce((n, c) => n + (lane.cells[c.uuid]?.length ?? 0), 0)
}
function laneProgress(lane: Lane): number {
  const total = laneCount(lane)
  return total ? Math.round((laneDone(lane) / total) * 100) : 0
}

// Total por coluna somando todas as raias (é o que o WIP conta).
function columnCount(column: BoardColumn): number {
  return lanes.value.reduce((n, l) => n + (l.cells[column.uuid]?.length ?? 0), 0)
}
const totalCards = computed(() => columns.value.reduce((n, c) => n + columnCount(c), 0))

const SPRINT_STATUS: Record<SprintStatus, { label: string; class: string }> = {
  planned: { label: 'Planejada', class: 'bg-surface-2 text-muted' },
  active: { label: 'Ativa', class: 'bg-brand-100 text-brand-700 dark:bg-brand-900/50 dark:text-brand-100' },
  completed: { label: 'Concluída', class: 'bg-surface-2 text-subtle' },
}

// --- Filtros (no cliente) ---
const filters = ref<BoardFilters>({ search: '', assignee: '', priority: '', flag: '', column: '' })
const filtersActive = computed(() => hasCardFilters(filters.value))
const canDragCards = computed(() => !filtersActive.value && sort.value === 'position')

function visibleCards(cards: Card[]): Card[] {
  return selectBoardCards(cards, filters.value, sort.value)
}

const tableLanes = computed<TableLane[]>(() => scopedLanes.value.map((lane) => ({
  key: lane.key,
  sprint: lane.sprint,
  cards: visibleCards(columns.value.flatMap((column) => lane.cells[column.uuid] ?? [])),
})))
const visibleCount = computed(() => tableLanes.value.reduce((count, lane) => count + lane.cards.length, 0))
const metricsScope = computed(() => scope.value === 'active' ? activeSprint.value?.uuid ?? 'all' : scope.value)
const groupedTableLanes = computed(() => groupTableLanes(tableLanes.value, groupBy.value, columns.value, meta.priorities)
  .map(lane => ({ ...lane, cards: selectBoardCards(lane.cards, filters.value, sort.value) })))
const currentViewSettings = computed<BoardViewSettings>(() => ({
  view: view.value === 'kanban' ? 'kanban' : 'table', filters: { ...filters.value }, sort: sort.value,
  scope: scope.value, groupBy: groupBy.value, visibleFields: [...visibleFields.value],
}))
function applySavedView(settings: BoardViewSettings) {
  view.value = settings.view
  filters.value = { ...settings.filters }
  sort.value = settings.sort
  groupBy.value = settings.groupBy
  visibleFields.value = [...settings.visibleFields]
  const validScope = ['all', 'active', 'backlog'].includes(settings.scope) || sprints.value.some(s => s.uuid === settings.scope)
  scope.value = validScope ? settings.scope : 'all'
  if (!validScope) toast.warning('A sprint desta visualização não existe mais. Exibindo todas as sprints.')
}

// A seleção é limitada às tarefas exibidas; filtros nunca deixam alvos ocultos.
const selectedUuids = ref<string[]>([])
const visibleUuids = computed(() => tableLanes.value.flatMap(lane => lane.cards.map(card => card.uuid)))
const actionBusy = ref(false)
const savingRows = ref(new Set<string>())
const mutationBusy = computed(() => actionBusy.value || savingRows.value.size > 0)
let reloadPending = false
watch(mutationBusy, busy => {
  if (!busy && reloadPending && !disposed) { reloadPending = false; void reload() }
})
const bulkOpen = ref(false)
const bulkTargets = ref<string[]>([])
const actionError = ref('')
const duplicateTarget = ref<Card | null>(null)
watch([filters, scope, groupBy, view], () => { selectedUuids.value = [] }, { deep: true })
watch(visibleUuids, uuids => { selectedUuids.value = selectedUuids.value.filter(uuid => uuids.includes(uuid)) })
function rowSaving(uuid: string, busy: boolean) {
  const next = new Set(savingRows.value)
  if (busy) next.add(uuid)
  else next.delete(uuid)
  savingRows.value = next
}
function selectCards(uuids: string[], selected: boolean) {
  if (mutationBusy.value) return
  const visible = new Set(visibleUuids.value)
  const next = new Set(selectedUuids.value)
  for (const uuid of uuids) { if (selected && visible.has(uuid)) next.add(uuid); else next.delete(uuid) }
  if (next.size > 100) { toast.warning('Selecione até 100 tarefas por lote. Use os filtros para reduzir a seleção.'); return }
  selectedUuids.value = [...next]
}
function selectAllVisible(event: Event) {
  const input = event.target as HTMLInputElement
  const selected = input.checked
  input.checked = visibleUuids.value.length > 0 && selectedUuids.value.length === visibleUuids.value.length
  input.indeterminate = selectedUuids.value.length > 0 && selectedUuids.value.length < visibleUuids.value.length
  selectCards(visibleUuids.value, selected)
}
function openBulkEdit() {
  if (mutationBusy.value || !selectedUuids.value.length) return
  bulkTargets.value = [...selectedUuids.value]
  actionError.value = ''
  bulkOpen.value = true
}
async function applyBulkEdit(changes: BulkCardChanges) {
  if (mutationBusy.value) return
  actionBusy.value = true
  actionError.value = ''
  try {
    const { data } = await api.patch<Wrapped<Card[]>>(`/projects/${projectUuid}/cards/bulk`, { card_uuids: bulkTargets.value, changes })
    if (disposed) return
    for (const card of data.data) mergeConfirmedCard(card)
    selectedUuids.value = []
    bulkOpen.value = false
    toast.success(`${data.data.length} tarefas atualizadas.`)
    await reload()
  } catch (e) { if (!disposed) actionError.value = errorMessage(e, 'Não foi possível aplicar o lote.') }
  finally { actionBusy.value = false }
}
function requestDuplicate(card: Card) {
  if (mutationBusy.value) return
  actionError.value = ''
  duplicateTarget.value = card
}
async function duplicateCard() {
  if (!duplicateTarget.value || mutationBusy.value) return
  actionBusy.value = true
  actionError.value = ''
  try {
    const { data } = await api.post<Wrapped<Card>>(`/cards/${duplicateTarget.value.uuid}/duplicate`)
    if (disposed) return
    mergeConfirmedCard(data.data)
    duplicateTarget.value = null
    toast.success('Tarefa duplicada.')
    openEditCard(data.data)
    await reload()
  } catch (e) { if (!disposed) actionError.value = errorMessage(e, 'Não foi possível duplicar a tarefa.') }
  finally { actionBusy.value = false }
}

function clearFilters() {
  filters.value = { search: '', assignee: '', priority: '', flag: '', column: '' }
  sort.value = 'position'
}

// --- Carregamento (sempre todas as sprints: as raias fazem o recorte) ---
let loadSequence = 0
let disposed = false
async function loadBoard() {
  const sequence = ++loadSequence
  const { data } = await api.get<BoardResponse>(`/projects/${projectUuid}/board`, { params: { sprint: 'all' } })
  if (disposed || sequence !== loadSequence) return
  if (mutationBusy.value) { reloadPending = true; return }
  project.value = data.data
  columns.value = (data.data.columns ?? [])
    .slice()
    .sort((a, b) => a.position - b.position)
    .map((c) => ({ ...c, cards: (c.cards ?? []).slice().sort((x, y) => x.position - y.position) }))
  sprints.value = data.sprints ?? []
  if (!['all', 'active', 'backlog'].includes(scope.value) && !sprints.value.some((s) => s.uuid === scope.value)) scope.value = 'all'
  buildLanes()
  metricsRevision.value++
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    await Promise.all([loadBoard(), meta.load()])
  } catch (e) {
    error.value = errorMessage(e, 'Falha ao carregar o quadro.')
  } finally {
    loading.value = false
  }
}

async function reload() {
  if (mutationBusy.value) { reloadPending = true; return }
  refreshing.value = true
  try {
    await loadBoard()
  } catch (e) {
    toast.error(errorMessage(e, 'Falha ao atualizar o quadro.'))
  } finally {
    refreshing.value = false
  }
}

/** Aplica a resposta confirmada antes do GET: as duas visões permanecem iguais
 * mesmo se a atualização complementar falhar. Mantém as posições por célula. */
function mergeConfirmedCard(card: Card) {
  loadSequence++
  const destination = lanes.value.find((lane) => lane.key === (card.sprint_uuid ?? 'backlog'))
  if (!destination || !destination.cells[card.board_column_uuid]) return
  for (const lane of lanes.value) {
    for (const column of columns.value) {
      lane.cells[column.uuid] = (lane.cells[column.uuid] ?? []).filter((item) => item.uuid !== card.uuid)
    }
  }
  const cell = destination.cells[card.board_column_uuid]!
  cell.splice(Math.max(0, Math.min(card.position, cell.length)), 0, card)
  for (const lane of lanes.value) {
    for (const cell of Object.values(lane.cells)) cell.forEach((item, position) => { item.position = position })
  }
  for (const column of columns.value) column.cards = lanes.value.flatMap((lane) => lane.cells[column.uuid] ?? [])
  metricsRevision.value++
}

async function onTableUpdated(card: Card) {
  mergeConfirmedCard(card)
  await reload()
}

function createInSprint(sprintUuid: string | null) {
  const column = columns.value[0]
  if (column) openCreateCard(column, sprintUuid)
}

function createFromToolbar() {
  const sprintUuid = scope.value === 'backlog' ? null : scope.value === 'all' || scope.value === 'active' ? activeSprint.value?.uuid ?? null : scope.value
  createInSprint(sprintUuid)
}

// --- Drag de cards: soltar noutra raia muda a sprint; noutra célula, a coluna ---
// eslint-disable-next-line @typescript-eslint/no-explicit-any
async function onCardChange(evt: any, column: BoardColumn, lane: Lane) {
  const change = evt.added ?? evt.moved
  if (!change) return
  const card: Card = change.element
  const position: number = change.newIndex
  try {
    const { data } = await api.patch<Wrapped<Card>>(`/cards/${card.uuid}/move`, {
      board_column_uuid: column.uuid,
      sprint_uuid: lane.sprint?.uuid ?? null,
      position,
    })
    mergeConfirmedCard(data.data)
  } catch (e) {
    if (isAxiosError(e) && e.response?.status === 422) {
      const msg = (e.response.data as { errors?: Record<string, string[]> }).errors?.board_column_uuid?.[0]
      toast.error(msg ?? 'Movimento não permitido.')
    } else {
      toast.error('Falha ao mover o card.')
    }
    await reload()
  }
}

async function onColumnReorder() {
  columns.value.forEach((c, i) => (c.position = i))
  try {
    await api.patch(`/projects/${projectUuid}/columns/reorder`, { column_uuids: columns.value.map((c) => c.uuid) })
  } catch (e) {
    toast.error(errorMessage(e, 'Falha ao reordenar as colunas.'))
    await reload()
  }
}

async function changePriority(card: Card, priority: Priority) {
  const previous = card.priority
  card.priority = priority
  try {
    await api.put(`/cards/${card.uuid}`, { priority })
  } catch (e) {
    card.priority = previous
    toast.error(errorMessage(e, 'Falha ao alterar a prioridade.'))
  }
}

// --- Ações rápidas de sprint (o restante fica no gerenciador) ---
const sprintBusy = ref<string | null>(null)

async function activateSprint(sprint: Sprint) {
  sprintBusy.value = sprint.uuid
  try {
    await api.post(`/sprints/${sprint.uuid}/activate`)
    toast.success(`“${sprint.name}” ativada.`)
    await reload()
  } catch (e) {
    toast.error(errorMessage(e, 'Falha ao ativar a sprint.'))
  } finally {
    sprintBusy.value = null
  }
}

async function reopenSprint(sprint: Sprint) {
  sprintBusy.value = sprint.uuid
  try {
    await api.post(`/sprints/${sprint.uuid}/reopen`)
    toast.success(`“${sprint.name}” reaberta.`)
    await reload()
  } catch (e) {
    toast.error(errorMessage(e, 'Falha ao reabrir a sprint.'))
  } finally {
    sprintBusy.value = null
  }
}

// --- Modais ---
const cardModalOpen = ref(false)
const editingCard = ref<Card | null>(null)
const cardInitialTab = ref<'details' | 'comments'>('details')
const cardOpenSequence = ref(0)
const createColumnUuid = ref('')
const createSprintUuid = ref<string | null>(null)
const columnModalOpen = ref(false)
const editingColumn = ref<BoardColumn | null>(null)
const sprintsOpen = ref(false)
const deletingCard = ref<Card | null>(null)
const deletingColumn = ref<BoardColumn | null>(null)
const deletingBusy = ref(false)

function openCreateCard(column: BoardColumn, sprintUuid: string | null) {
  cardInitialTab.value = 'details'
  cardOpenSequence.value++
  editingCard.value = null
  createColumnUuid.value = column.uuid
  createSprintUuid.value = sprintUuid
  cardModalOpen.value = true
}

function openEditCard(card: Card, initialTab: 'details' | 'comments' = 'details') {
  cardInitialTab.value = initialTab
  cardOpenSequence.value++
  editingCard.value = card
  createColumnUuid.value = card.board_column_uuid
  createSprintUuid.value = card.sprint_uuid
  cardModalOpen.value = true
}

async function onCardSaved() {
  cardModalOpen.value = false
  await reload()
}

function openCreateColumn() {
  editingColumn.value = null
  columnModalOpen.value = true
}

function openEditColumn(column: BoardColumn) {
  editingColumn.value = column
  columnModalOpen.value = true
}

async function onColumnSaved() {
  columnModalOpen.value = false
  await reload()
}

async function confirmDeleteCard() {
  if (!deletingCard.value) return
  deletingBusy.value = true
  try {
    await api.delete(`/cards/${deletingCard.value.uuid}`)
    toast.success('Card excluído.')
    deletingCard.value = null
    await reload()
  } catch (e) {
    toast.error(errorMessage(e, 'Falha ao excluir o card.'))
  } finally {
    deletingBusy.value = false
  }
}

async function confirmDeleteColumn() {
  if (!deletingColumn.value) return
  deletingBusy.value = true
  try {
    await api.delete(`/columns/${deletingColumn.value.uuid}`)
    toast.success('Coluna excluída.')
    deletingColumn.value = null
    await reload()
  } catch (e) {
    toast.error(errorMessage(e, 'Falha ao excluir a coluna.'))
  } finally {
    deletingBusy.value = false
  }
}

// --- Pan do quadro (arrastar o fundo nos dois eixos) ---
const boardEl = ref<HTMLElement | null>(null)
let panning = false
let panStartX = 0
let panStartY = 0
let panStartLeft = 0
let panStartTop = 0

function onPanStart(e: MouseEvent) {
  if (e.button !== 0) return
  const target = e.target as HTMLElement
  if (target.closest('button, a, input, select, textarea, label, .col-handle, .card-item')) return
  const el = boardEl.value
  if (!el) return
  panning = true
  panStartX = e.clientX
  panStartY = e.clientY
  panStartLeft = el.scrollLeft
  panStartTop = el.scrollTop
  el.classList.add('is-panning')
  window.addEventListener('mousemove', onPanMove)
  window.addEventListener('mouseup', onPanEnd)
}
function onPanMove(e: MouseEvent) {
  if (!panning || !boardEl.value) return
  e.preventDefault()
  boardEl.value.scrollLeft = panStartLeft - (e.clientX - panStartX)
  boardEl.value.scrollTop = panStartTop - (e.clientY - panStartY)
}
function onPanEnd() {
  panning = false
  boardEl.value?.classList.remove('is-panning')
  window.removeEventListener('mousemove', onPanMove)
  window.removeEventListener('mouseup', onPanEnd)
}

// --- Deep-link ?card=uuid (vindo de notificação) ---
function findCard(uuid: string): Card | undefined {
  for (const col of columns.value) {
    const found = (col.cards ?? []).find((c) => c.uuid === uuid)
    if (found) return found
  }
  return undefined
}

async function openCardFromQuery() {
  const uuid = route.query.card
  if (typeof uuid !== 'string' || !uuid) return
  const path = route.path
  const isCurrent = () => !disposed && route.path === path && route.params.uuid === projectUuid && route.query.card === uuid
  let card = findCard(uuid)
  if (!card) {
    try {
      const { data } = await api.get<Wrapped<Card>>(`/cards/${uuid}`)
      card = data.data
    } catch {
      if (isCurrent()) toast.warning('Card não encontrado.')
    }
  }
  if (!isCurrent()) return
  if (card && card.project_id === project.value?.id) openEditCard(card, route.query.tab === 'comments' ? 'comments' : 'details')
  else if (card) toast.warning('Esta tarefa pertence a outro projeto.')
  await router.replace({ query: { ...route.query, card: undefined, tab: undefined } })
}

watch(
  () => route.query.card,
  (v) => {
    if (v && !loading.value) void openCardFromQuery()
  },
)

// --- Realtime (Echo/Reverb) + presença ---
const presence = ref<PresenceMember[]>([])
let reloadTimer: ReturnType<typeof setTimeout> | null = null
const channelName = `project.${projectUuid}`

function scheduleReload() {
  if (reloadTimer) clearTimeout(reloadTimer)
  reloadTimer = setTimeout(() => void reload(), 400)
}

function subscribeRealtime() {
  const echo = initEcho()
  if (!echo) return
  echo
    .private(channelName)
    .listen('.card.changed', scheduleReload)
    .listen('.column.changed', scheduleReload)
    .listen('.sprint.changed', scheduleReload)
    .listen('.comment.changed', scheduleReload)
    .listen('.attachment.changed', scheduleReload)

  echo
    .join(channelName)
    .here((members: PresenceMember[]) => (presence.value = members))
    .joining((m: PresenceMember) => {
      if (!presence.value.some((x) => x.uuid === m.uuid)) presence.value.push(m)
    })
    .leaving((m: PresenceMember) => (presence.value = presence.value.filter((x) => x.uuid !== m.uuid)))
}

onBeforeUnmount(() => {
  disposed = true
  if (reloadTimer) clearTimeout(reloadTimer)
  getEcho()?.leave(channelName)
  window.removeEventListener('mousemove', onPanMove)
  window.removeEventListener('mouseup', onPanEnd)
})

onMounted(async () => {
  await load()
  if (disposed) return
  subscribeRealtime()
  await openCardFromQuery()
})
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col">
    <header class="shrink-0" :inert="mutationBusy">
      <div class="mb-2 flex items-center gap-2 text-sm text-muted sm:mb-4">
        <RouterLink :to="{ name: 'projects' }" class="hover:text-content">Projetos</RouterLink>
        <span aria-hidden="true">/</span><span class="truncate">{{ project?.name ?? 'Carregando…' }}</span>
      </div>
      <div class="flex flex-wrap items-center gap-2 sm:gap-3">
        <img v-if="project?.logo_url" :src="project.logo_url" alt="" class="h-10 w-10 rounded-lg border border-border object-cover" />
        <span v-else-if="project" class="h-9 w-1 rounded-full" :style="{ backgroundColor: project.color }" />
        <h1 class="text-xl font-bold tracking-tight text-content sm:text-2xl">Tarefas</h1>
        <span v-if="project?.is_archived" class="badge bg-surface-2 text-muted">Projeto arquivado</span>
        <div class="ml-auto flex flex-wrap items-center gap-2">
          <PresenceAvatars :members="presence" />
          <button class="btn-secondary" :disabled="loading || !!error" aria-label="Nova coluna" title="Nova coluna" @click="openCreateColumn"><AppIcon name="columns" class="h-4 w-4" /><span class="hidden sm:inline">Nova coluna</span></button>
          <button class="btn-secondary" :disabled="loading || !!error" @click="sprintsOpen = true"><AppIcon name="flag" class="h-4 w-4" /> Sprints</button>
        </div>
      </div>
      <p v-if="project?.description" class="mt-2 line-clamp-1 text-sm text-muted sm:line-clamp-2" :title="project.description">{{ project.description }}</p>
      <div class="mt-3 flex items-center gap-5 border-b border-border sm:mt-5" aria-label="Visualizações do projeto">
        <button v-for="tab in ([{ key: 'table', label: 'Tabela', icon: 'columns' }, { key: 'kanban', label: 'Kanban', icon: 'board' }, { key: 'metrics', label: 'Métricas', icon: 'chart' }] as const)" :key="tab.key" class="flex min-h-10 items-center gap-2 border-b-2 px-1 pb-3 text-sm font-medium transition" :class="view === tab.key ? 'border-brand-500 text-content' : 'border-transparent text-muted hover:text-content'" :aria-pressed="view === tab.key" @click="view = tab.key">
          <AppIcon :name="tab.icon" class="h-4 w-4" /> {{ tab.label }}
        </button>
      </div>
    </header>

    <BoardToolbar v-if="!loading && !error" v-model:filters="filters" v-model:sort="sort" v-model:scope="scope" v-model:visible-fields="visibleFields" v-model:group-by="groupBy" :sprints="sprints" :columns="columns" :view="view" :filtered="filtersActive" :can-create="!!columns.length && !mutationBusy" :refreshing="refreshing" :disabled="mutationBusy" @create="createFromToolbar" @clear="clearFilters" @refresh="reload">
      <template #views><SavedBoardViews :project-uuid="projectUuid" :settings="currentViewSettings" :disabled="mutationBusy" @apply="applySavedView" /></template>
    </BoardToolbar>

    <p v-if="loading" class="py-8 text-sm text-muted" role="status">Carregando tarefas…</p>
    <div v-else-if="error" class="my-5 rounded-lg bg-red-100 p-4 text-sm text-red-800 dark:bg-red-900/40 dark:text-red-200" role="alert">
      <p>{{ error }}</p><button class="mt-3 underline" @click="load">Tentar novamente</button>
    </div>
    <div v-else-if="scope === 'active' && !activeSprint" class="flex flex-1 flex-col items-center justify-center gap-3 py-12 text-center">
      <AppIcon name="flag" class="h-8 w-8 text-muted" /><p class="font-semibold">Nenhuma sprint ativa</p>
      <p class="text-sm text-muted">Ative uma sprint para acompanhar as tarefas deste ciclo.</p><button class="btn-secondary" @click="sprintsOpen = true">Gerenciar sprints</button>
    </div>
    <div v-else-if="view === 'metrics'" class="min-h-0 flex-1 overflow-auto py-6">
      <p class="mb-5 text-sm text-muted">Indicadores de fluxo para o escopo de sprint selecionado.</p>
      <MetricsModal :key="metricsRevision" :project-uuid="projectUuid" :sprints="sprints" :initial-scope="metricsScope" embedded />
    </div>
    <div v-else-if="view === 'table'" class="min-h-0 flex-1 overflow-auto py-3 sm:py-5">
      <div class="sticky top-0 z-20 mb-4 flex flex-wrap items-center gap-2 border-b border-border bg-surface py-2 text-sm">
        <label class="flex min-h-9 items-center gap-2 text-muted"><input type="checkbox" class="h-4 w-4 accent-brand-500" :checked="visibleUuids.length > 0 && selectedUuids.length === visibleUuids.length" :indeterminate="selectedUuids.length > 0 && selectedUuids.length < visibleUuids.length" :disabled="mutationBusy || !visibleUuids.length" aria-label="Selecionar todas as tarefas visíveis" @change="selectAllVisible" /><span aria-live="polite">{{ selectedUuids.length ? `${selectedUuids.length} selecionadas` : `${visibleCount} de ${totalCards} tarefas` }}</span></label>
        <template v-if="selectedUuids.length">
          <button class="btn-primary" :disabled="mutationBusy" @click="openBulkEdit">Editar selecionadas</button>
          <button class="btn-ghost" :disabled="mutationBusy" @click="selectedUuids = []">Limpar seleção</button>
        </template>
      </div>
      <div v-if="filtersActive && !visibleCount" class="mb-4 flex flex-wrap items-center gap-3 rounded-lg bg-surface-2 p-4 text-sm text-muted">
        Nenhuma tarefa corresponde aos filtros.<button class="font-semibold text-content underline" @click="clearFilters">Limpar filtros</button>
      </div>
      <SprintTableView :lanes="groupedTableLanes" :columns="columns" :visible-fields="visibleFields" :group-by="groupBy" :selected-uuids="selectedUuids" :busy="mutationBusy" @select="selectCards" @saving="rowSaving" @duplicate="requestDuplicate" @open="openEditCard" @create="createInSprint" @updated="onTableUpdated" @refresh="reload" />
    </div>

    <!-- Quadro: raias (sprints) empilhadas sobre as mesmas colunas -->
    <div v-else ref="boardEl" class="board-pan min-h-0 flex-1 overflow-auto overscroll-contain py-4" @mousedown="onPanStart">
      <p v-if="!canDragCards" class="mb-3 text-sm text-muted">{{ visibleCount }} tarefas. Limpe os filtros e use a ordem do quadro para arrastar.</p>
      <div class="min-w-max">
        <!-- Cabeçalho das colunas: fixo no topo, arrastável para reordenar -->
        <draggable
          v-model="columns"
          item-key="uuid"
          handle=".col-handle"
          class="sticky top-0 z-20 mb-2 flex items-start gap-3 bg-canvas pb-2 pt-0.5"
          ghost-class="sortable-ghost"
          @end="onColumnReorder"
        >
          <template #item="{ element: column }">
            <div class="w-[300px] shrink-0 overflow-hidden rounded-2xl border border-border bg-surface/80 shadow-sm backdrop-blur">
              <span class="block h-1.5 w-full" :style="{ backgroundColor: column.color }" />
              <header class="flex items-center gap-1.5 px-3 py-2">
                <button class="col-handle cursor-grab rounded p-0.5 text-subtle hover:text-muted active:cursor-grabbing" aria-label="Arrastar coluna">
                  <AppIcon name="grip" class="h-4 w-4" />
                </button>
                <h2 class="min-w-0 flex-1 truncate text-sm font-bold text-content">{{ column.name }}</h2>
                <AppIcon v-if="column.is_done" name="check" class="h-3.5 w-3.5 text-moss" aria-label="Coluna de conclusão" />
                <span
                  class="rounded-full bg-surface-2 px-2 py-0.5 text-[11px] font-semibold text-muted"
                  :class="{ 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300': column.wip_limit != null && columnCount(column) >= column.wip_limit }"
                  :title="column.wip_limit != null ? `Limite de WIP: ${column.wip_limit}` : undefined"
                >
                  {{ columnCount(column) }}{{ column.wip_limit != null ? ` / ${column.wip_limit}` : '' }}
                </span>
                <button class="rounded-lg p-1 text-subtle hover:bg-surface-2 hover:text-content" aria-label="Editar coluna" @click="openEditColumn(column)">
                  <AppIcon name="edit" class="h-3.5 w-3.5" />
                </button>
                <button class="rounded-lg p-1 text-subtle hover:bg-surface-2 hover:text-red-700" aria-label="Excluir coluna" @click="deletingColumn = column">
                  <AppIcon name="trash" class="h-3.5 w-3.5" />
                </button>
              </header>
            </div>
          </template>

          <template #footer>
            <button
              key="add-column"
              class="flex h-14 w-56 shrink-0 items-center justify-center gap-1.5 rounded-2xl border-2 border-dashed border-border text-sm font-medium text-muted hover:border-brand-400 hover:text-content"
              @click="openCreateColumn"
            >
              <AppIcon name="plus" class="h-4 w-4" />
              Nova coluna
            </button>
          </template>
        </draggable>

        <!-- Uma raia por sprint (+ Backlog + seção de concluídas) -->
        <template v-for="(lane, index) in scopedLanes" :key="lane.key">
          <!-- Divisória da seção "Sprints concluídas" -->
          <button
            v-if="isFirstCompleted(index)"
            class="mb-2 mt-5 flex w-full items-center gap-2 rounded-xl px-2 py-1.5 text-left text-muted hover:bg-surface-2/60"
            @click="completedCollapsed = !completedCollapsed"
          >
            <AppIcon name="chevronDown" class="h-4 w-4 transition-transform" :class="completedCollapsed ? '-rotate-90' : ''" />
            <AppIcon name="check" class="h-4 w-4 text-moss" />
            <span class="text-sm font-semibold">Sprints concluídas ({{ completedCount }})</span>
          </button>

          <section
            v-show="lane.group !== 'completed' || !completedCollapsed || scope !== 'all'"
            class="mb-3 rounded-2xl border border-border bg-surface/70 p-2 shadow-sm backdrop-blur"
            :class="{ 'opacity-75': lane.group === 'completed', 'ring-1 ring-brand-400/40': lane.sprint?.status === 'active' }"
          >
            <!-- Cabeçalho da raia -->
            <div class="flex items-center gap-1 px-1 py-1">
              <button class="flex min-w-0 flex-1 items-center gap-2 rounded-lg px-1 py-0.5 text-left hover:bg-surface-2/70" @click="toggleLane(lane.key)">
                <AppIcon name="chevronDown" class="h-4 w-4 shrink-0 text-subtle transition-transform" :class="collapsed.has(lane.key) ? '-rotate-90' : ''" />
                <AppIcon :name="lane.sprint ? 'flag' : 'archive'" class="h-4 w-4 shrink-0" :class="lane.sprint?.status === 'active' ? 'text-brand-500' : 'text-subtle'" />
                <span class="truncate text-sm font-bold text-content">{{ lane.sprint?.name ?? 'Backlog' }}</span>
                <span class="shrink-0 rounded-full bg-surface-2 px-2 py-0.5 text-[10px] font-semibold text-muted">
                  {{ laneDone(lane) }}/{{ laneCount(lane) }}
                </span>
                <span v-if="lane.sprint" class="badge shrink-0" :class="SPRINT_STATUS[lane.sprint.status].class">
                  {{ SPRINT_STATUS[lane.sprint.status].label }}
                </span>
                <span v-if="lane.sprint?.starts_at || lane.sprint?.ends_at" class="hidden shrink-0 text-xs text-subtle md:inline">
                  {{ lane.sprint?.starts_at ?? '—' }} → {{ lane.sprint?.ends_at ?? '—' }}
                </span>
                <span v-if="lane.sprint?.goal" class="hidden min-w-0 truncate text-xs text-muted lg:inline" :title="lane.sprint.goal">
                  · {{ lane.sprint.goal }}
                </span>
              </button>

              <!-- Barra de progresso da raia -->
              <div v-if="laneCount(lane)" class="hidden h-1.5 w-24 shrink-0 overflow-hidden rounded-full bg-surface-2 sm:block" :title="`${laneProgress(lane)}% concluído`">
                <div class="h-full rounded-full bg-moss transition-all" :style="{ width: `${laneProgress(lane)}%` }" />
              </div>

              <!-- Ações rápidas -->
              <button
                v-if="lane.sprint?.status === 'planned'"
                class="btn-secondary px-2.5 py-1 text-xs"
                :disabled="sprintBusy !== null"
                @click="activateSprint(lane.sprint)"
              >
                <AppIcon name="play" class="h-3.5 w-3.5" />
                Ativar
              </button>
              <button
                v-if="lane.sprint?.status === 'completed'"
                class="btn-secondary px-2.5 py-1 text-xs"
                :disabled="sprintBusy !== null"
                @click="reopenSprint(lane.sprint)"
              >
                <AppIcon name="rotate" class="h-3.5 w-3.5" />
                Reabrir
              </button>
              <button
                v-if="lane.sprint"
                class="rounded-lg p-1 text-subtle hover:bg-surface-2 hover:text-content"
                aria-label="Gerenciar sprints"
                title="Gerenciar sprints"
                @click="sprintsOpen = true"
              >
                <AppIcon name="dots" class="h-4 w-4" />
              </button>
            </div>

            <!-- Células: uma por coluna -->
            <div v-if="!collapsed.has(lane.key)" class="mt-1 flex gap-3">
              <div v-for="column in columns" :key="column.uuid" class="w-[300px] shrink-0">
                <draggable
                  v-if="canDragCards"
                  v-model="lane.cells[column.uuid]"
                  :group="{ name: 'cards' }"
                  item-key="uuid"
                  class="flex min-h-[64px] flex-col gap-2 rounded-xl bg-surface-2/60 p-1.5"
                  ghost-class="sortable-ghost"
                  @change="onCardChange($event, column, lane)"
                >
                  <template #item="{ element }">
                    <CardCard
                      :card="element"
                      :active-sprint-uuid="activeSprint?.uuid ?? null"
                      @open="openEditCard"
                      @edit="openEditCard"
                      @remove="deletingCard = $event"
                      @priority="changePriority"
                    />
                  </template>
                </draggable>

                <!-- Modo filtrado: somente leitura -->
                <div v-else class="flex min-h-[64px] flex-col gap-2 rounded-xl bg-surface-2/60 p-1.5">
                  <CardCard
                    v-for="card in visibleCards(lane.cells[column.uuid] ?? [])"
                    :key="card.uuid"
                    :card="card"
                    :active-sprint-uuid="activeSprint?.uuid ?? null"
                    @open="openEditCard"
                    @edit="openEditCard"
                    @remove="deletingCard = $event"
                    @priority="changePriority"
                  />
                </div>

                <button
                  v-if="lane.group !== 'completed'"
                  class="mt-1 flex w-full items-center justify-center gap-1 rounded-lg px-2 py-1 text-[11px] font-medium text-subtle hover:bg-surface-2 hover:text-content"
                  @click="openCreateCard(column, lane.sprint?.uuid ?? null)"
                >
                  <AppIcon name="plus" class="h-3 w-3" />
                  Nova tarefa
                </button>
              </div>
            </div>
          </section>
        </template>
      </div>
    </div>

    <CardModal
      v-if="cardModalOpen"
      :key="`${editingCard?.uuid ?? 'new'}:${cardOpenSequence}`"
      :initial-tab="cardInitialTab"
      :project-uuid="projectUuid"
      :columns="columns"
      :sprints="sprints"
      :card="editingCard"
      :default-column-uuid="createColumnUuid"
      :default-sprint-uuid="createSprintUuid"
      @close="cardModalOpen = false"
      @saved="onCardSaved"
      @checklist-changed="reload"
      @duplicate="requestDuplicate"
    />

    <BulkEditModal v-if="bulkOpen" :count="bulkTargets.length" :columns="columns" :busy="actionBusy" :error="actionError" @close="!actionBusy && (bulkOpen = false)" @apply="applyBulkEdit" />
    <AppModal v-if="duplicateTarget" title="Duplicar tarefa" size="md" @close="!actionBusy && (duplicateTarget = null)">
      <p class="text-sm text-content">Criar uma cópia de “{{ duplicateTarget.title }}”?</p>
      <p class="mt-3 text-sm text-muted">A cópia usa os dados salvos e inclui descrição, responsável, prioridade, prazo e etiquetas. Checklists, comentários, anexos e histórico não são copiados. Tarefas concluídas voltam à primeira coluna; sprints concluídas vão para o Backlog.</p>
      <p v-if="actionError" class="mt-3 text-sm text-red-700 dark:text-red-300" role="alert">{{ actionError }}</p>
      <template #footer><button class="btn-secondary" :disabled="actionBusy" @click="duplicateTarget = null">Cancelar</button><button class="btn-primary" :disabled="mutationBusy" @click="duplicateCard">{{ actionBusy ? 'Duplicando…' : 'Criar cópia' }}</button></template>
    </AppModal>

    <ColumnModal
      v-if="columnModalOpen"
      :project-uuid="projectUuid"
      :column="editingColumn"
      :columns-count="columns.length"
      @close="columnModalOpen = false"
      @saved="onColumnSaved"
    />

    <SprintManagerModal v-if="sprintsOpen" :project-uuid="projectUuid" :sprints="sprints" @close="sprintsOpen = false" @changed="reload" />

    <ConfirmDialog
      v-if="deletingCard"
      title="Excluir card"
      :message="`Excluir “${deletingCard.title}”?`"
      confirm-label="Excluir"
      danger
      :loading="deletingBusy"
      @confirm="confirmDeleteCard"
      @cancel="deletingCard = null"
    />

    <ConfirmDialog
      v-if="deletingColumn"
      title="Excluir coluna"
      :message="`Excluir “${deletingColumn.name}” e os ${columnCount(deletingColumn)} card(s) dela?`"
      confirm-label="Excluir"
      danger
      :loading="deletingBusy"
      @confirm="confirmDeleteColumn"
      @cancel="deletingColumn = null"
    />
  </div>
</template>
