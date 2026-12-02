<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { api, errorMessage } from '@/lib/api'
import { formatDate } from '@/lib/format'
import type { MyTask, MyTaskBucket, MyTasksResponse, Priority, PriorityOption, Project, Wrapped } from '@/types'
import AppIcon from '@/components/AppIcon.vue'

const buckets: { key: MyTaskBucket; label: string }[] = [
  { key: 'all', label: 'Em aberto' },
  { key: 'overdue', label: 'Atrasadas' },
  { key: 'today', label: 'Hoje' },
  { key: 'upcoming', label: 'Próximas' },
  { key: 'no_date', label: 'Sem prazo' },
  { key: 'completed', label: 'Concluídas' },
]
const bucket = ref<MyTaskBucket>('all')
const search = ref('')
const projectUuid = ref('')
const priority = ref<Priority | ''>('')
const page = ref(1)
const result = ref<MyTasksResponse | null>(null)
const projects = ref<Project[]>([])
const priorities = ref<PriorityOption[]>([])
const loading = ref(true)
const refreshing = ref(false)
const error = ref('')
const optionsError = ref('')
let request = 0
let disposed = false
let filterTimer: ReturnType<typeof setTimeout> | undefined
let pollTimer: ReturnType<typeof setInterval> | undefined
let lastLoadedAt = 0

const hasFilters = computed(() => !!(search.value.trim() || projectUuid.value || priority.value))
const groups = computed(() => buckets.filter(b => b.key !== 'all').map(b => ({
  ...b,
  tasks: result.value?.data.filter(task => task.due_bucket === b.key) ?? [],
})).filter(group => group.tasks.length))
const firstItem = computed(() => result.value?.meta.total ? (result.value.meta.current_page - 1) * result.value.meta.per_page + 1 : 0)
const lastItem = computed(() => firstItem.value + (result.value?.data.length ?? 0) - 1)

function taskRoute(task: MyTask) {
  return { name: 'board', params: { uuid: task.project.uuid }, query: { card: task.uuid } }
}

function priorityLabel(slug: Priority): string {
  return priorities.value.find(p => p.slug === slug)?.name ?? ({ low: 'Baixa', medium: 'Média', high: 'Alta', urgent: 'Urgente' }[slug])
}

function priorityColor(slug: Priority): string | undefined {
  return priorities.value.find(p => p.slug === slug)?.color
}

async function load(background = false) {
  if (disposed || (background && (loading.value || refreshing.value || filterTimer))) return
  const current = ++request
  if (background) refreshing.value = true
  else loading.value = true
  error.value = ''
  try {
    const { data } = await api.get<MyTasksResponse>('/my-tasks', { params: {
      bucket: bucket.value, search: search.value.trim() || undefined,
      project_uuid: projectUuid.value || undefined, priority: priority.value || undefined,
      page: page.value, per_page: 25,
    } })
    if (disposed || current !== request) return
    // Uma atualização pode remover a última tarefa da última página.
    if (data.meta.last_page < page.value) {
      page.value = Math.max(1, data.meta.last_page)
      await load()
      return
    }
    result.value = data
    lastLoadedAt = Date.now()
  } catch (e) {
    if (!disposed && current === request) error.value = errorMessage(e, 'Não foi possível carregar suas tarefas.')
  } finally {
    if (!disposed && current === request) {
      loading.value = false
      refreshing.value = false
    }
  }
}

async function loadOptions() {
  optionsError.value = ''
  const responses = await Promise.allSettled([
    api.get<Wrapped<Project[]>>('/projects', { params: { archived: 0 } }),
    api.get<Wrapped<PriorityOption[]>>('/priorities'),
  ])
  if (disposed) return
  if (responses[0].status === 'fulfilled') projects.value = responses[0].value.data.data
  if (responses[1].status === 'fulfilled') priorities.value = responses[1].value.data.data
  if (responses.some(response => response.status === 'rejected')) optionsError.value = 'Algumas opções de filtro não carregaram.'
}

watch([search, projectUuid, priority, bucket], (values, previous) => {
  request++
  clearTimeout(filterTimer)
  page.value = 1
  result.value = null
  loading.value = true
  refreshing.value = false
  error.value = ''
  filterTimer = setTimeout(() => {
    filterTimer = undefined
    void load()
  }, values[0] !== previous[0] ? 300 : 0)
})

function changePage(next: number) {
  if (loading.value || next < 1 || next > (result.value?.meta.last_page ?? 1)) return
  page.value = next
  void load()
}

function clearFilters() {
  search.value = ''
  projectUuid.value = ''
  priority.value = ''
}

function refreshOnReturn() {
  if (document.visibilityState === 'visible' && Date.now() - lastLoadedAt > 5_000) void load(true)
}

onMounted(() => {
  void load()
  void loadOptions()
  window.addEventListener('focus', refreshOnReturn)
  document.addEventListener('visibilitychange', refreshOnReturn)
  pollTimer = setInterval(() => {
    if (document.visibilityState === 'visible') void load(true)
  }, 30_000)
})

onBeforeUnmount(() => {
  disposed = true
  request++
  clearTimeout(filterTimer)
  clearInterval(pollTimer)
  window.removeEventListener('focus', refreshOnReturn)
  document.removeEventListener('visibilitychange', refreshOnReturn)
})
</script>

<template>
  <div class="space-y-5">
    <header class="flex flex-wrap items-start justify-between gap-3">
      <div>
        <p class="text-[10px] font-semibold uppercase tracking-[0.18em] text-moss">Seu dia no FlowTree</p>
        <h1 class="mt-1 text-2xl font-extrabold text-content">Minhas tarefas</h1>
        <p class="mt-1 text-sm text-muted">Tudo que está com você, em todos os projetos ativos.</p>
      </div>
      <button type="button" class="btn-secondary" :disabled="loading || refreshing" @click="load(true)">
        <AppIcon name="rotate" class="h-4 w-4" :class="{ 'animate-spin': refreshing }" />
        Atualizar
      </button>
    </header>

    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-6" role="group" aria-label="Filtrar tarefas por prazo">
      <button
        v-for="option in buckets" :key="option.key" type="button"
        class="flex min-h-20 flex-col items-start justify-between gap-1 rounded-xl border p-3 text-left transition sm:p-4"
        :class="bucket === option.key ? 'border-brand-500 bg-brand-50 text-brand-700 dark:bg-brand-900/30 dark:text-brand-100' : 'border-border bg-surface text-muted hover:bg-surface-2'"
        :aria-pressed="bucket === option.key" @click="bucket = option.key"
      >
        <span class="text-xs font-semibold">{{ option.label }}</span>
        <span class="text-2xl font-bold tabular-nums" :class="{ 'text-content': bucket !== option.key }">{{ result?.summary[option.key] ?? '—' }}</span>
      </button>
    </div>

    <section class="space-y-3" aria-label="Lista de minhas tarefas" :aria-busy="loading">
      <div class="flex flex-wrap items-center gap-2 rounded-xl border border-border bg-surface p-3">
        <label class="relative min-w-0 basis-full sm:min-w-48 sm:flex-1 sm:basis-auto">
          <AppIcon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-subtle" />
          <input v-model="search" type="search" class="input w-full pl-9" placeholder="Buscar nas minhas tarefas…" aria-label="Buscar nas minhas tarefas" maxlength="200" />
        </label>
        <select v-model="projectUuid" class="input min-w-0 flex-1 sm:w-52 sm:flex-none" aria-label="Filtrar minhas tarefas por projeto">
          <option value="">Todos os projetos</option>
          <option v-for="project in projects" :key="project.uuid" :value="project.uuid">{{ project.name }}</option>
        </select>
        <select v-model="priority" class="input min-w-0 flex-1 sm:w-44 sm:flex-none" aria-label="Filtrar minhas tarefas por prioridade">
          <option value="">Toda prioridade</option>
          <option v-for="slug in (['low', 'medium', 'high', 'urgent'] as const)" :key="slug" :value="slug">{{ priorityLabel(slug) }}</option>
        </select>
        <button v-if="hasFilters" type="button" class="btn-ghost min-h-9 px-2 text-sm" @click="clearFilters">Limpar filtros</button>
      </div>

      <div v-if="optionsError" class="flex flex-wrap items-center gap-2 text-sm text-muted" role="status">
        <span>{{ optionsError }}</span>
        <button type="button" class="min-h-9 font-semibold text-brand-600 underline dark:text-brand-200" @click="loadOptions">Tentar novamente</button>
      </div>

      <div v-if="error" role="alert" class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-red-100 px-4 py-3 text-sm text-red-800 dark:bg-red-900/40 dark:text-red-200">
        <span>{{ error }}<template v-if="result"> Os dados anteriores continuam exibidos.</template></span>
        <button type="button" class="min-h-9 font-semibold underline" @click="load()">Tentar novamente</button>
      </div>

      <p v-if="loading" class="rounded-xl border border-border bg-surface px-4 py-12 text-center text-sm text-muted" role="status">Carregando suas tarefas…</p>

      <template v-else-if="result">
        <div class="flex flex-wrap justify-between gap-1 text-xs text-muted" aria-live="polite">
          <span v-if="result.meta.total">{{ firstItem }}–{{ lastItem }} de {{ result.meta.total }} tarefas<template v-if="result.meta.last_page > 1"> · Grupos desta página</template></span>
          <span v-else>0 tarefas neste recorte</span>
          <span v-if="result.today">Hoje: {{ formatDate(result.today) }}</span>
        </div>

        <div v-if="!result.data.length" class="panel flex flex-col items-center gap-3 px-5 py-12 text-center">
          <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-surface-2 text-moss"><AppIcon name="check" class="h-6 w-6" /></span>
          <h2 class="text-base font-semibold text-content">{{ bucket === 'today' ? 'Nenhuma tarefa para hoje.' : bucket === 'overdue' ? 'Nenhuma tarefa atrasada.' : 'Nenhuma tarefa neste recorte.' }}</h2>
          <p class="max-w-md text-sm text-muted">{{ hasFilters ? 'Experimente limpar os filtros ou escolher outro período.' : 'As tarefas atribuídas a você aparecem aqui, conforme o prazo e a conclusão.' }}</p>
          <button v-if="hasFilters" type="button" class="btn-secondary" @click="clearFilters">Limpar filtros</button>
          <RouterLink v-else :to="{ name: 'projects' }" class="btn-secondary">Ver projetos</RouterLink>
        </div>

        <section v-for="group in groups" :key="group.key" class="overflow-hidden rounded-xl border border-border bg-surface" :aria-label="group.label">
          <div class="flex items-center gap-2 border-b border-border bg-surface-2 px-4 py-3">
            <AppIcon :name="group.key === 'overdue' ? 'alert' : group.key === 'completed' ? 'check' : 'calendar'" class="h-4 w-4" :class="group.key === 'overdue' ? 'text-red-700 dark:text-red-300' : 'text-moss'" />
            <h2 class="text-sm font-bold text-content">{{ group.label }}</h2>
            <span class="rounded-full border border-border px-2 text-xs text-muted">{{ group.tasks.length }}</span>
          </div>
          <div class="hidden grid-cols-[minmax(0,1fr)_9rem_7.5rem_6rem_7rem] gap-3 border-b border-border px-4 py-2 text-xs text-subtle lg:grid" aria-hidden="true">
            <span>Tarefa</span><span>Projeto</span><span>Status</span><span>Prioridade</span><span>Prazo</span>
          </div>
          <ul class="divide-y divide-border">
            <li v-for="task in group.tasks" :key="task.uuid">
              <RouterLink :to="taskRoute(task)" class="grid grid-cols-2 items-start gap-x-4 gap-y-2 px-4 py-4 transition hover:bg-surface-2 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand-500 lg:grid-cols-[minmax(0,1fr)_9rem_7.5rem_6rem_7rem] lg:items-center lg:gap-3">
                <span class="col-span-2 min-w-0 lg:col-span-1">
                  <span class="block break-words text-sm font-semibold text-content">{{ task.title }}</span>
                  <span v-if="task.checklist_items_count" class="mt-1 inline-flex items-center gap-1 text-xs text-muted">
                    <AppIcon name="check" class="h-3.5 w-3.5" />
                    Checklist: {{ task.checklist_completed_count ?? 0 }} de {{ task.checklist_items_count }}
                  </span>
                </span>
                <span class="flex min-w-0 items-center gap-1.5 text-xs text-muted">
                  <span class="h-2 w-2 shrink-0 rounded-sm" :style="{ backgroundColor: task.project.color }" />
                  <span class="sr-only">Projeto: </span><span class="truncate" :title="task.project.name">{{ task.project.name }}</span>
                </span>
                <span class="flex min-w-0 items-center gap-1.5 text-xs text-content">
                  <span class="h-2 w-2 shrink-0 rounded-full" :style="{ backgroundColor: task.column.color }" />
                  <span class="sr-only">Status: </span><span class="truncate" :title="task.column.name">{{ task.column.name }}</span>
                </span>
                <span class="text-xs text-content">
                  <span class="sr-only">Prioridade: </span><span class="inline-flex rounded-md border border-border px-2 py-1" :style="{ borderLeftColor: priorityColor(task.priority), borderLeftWidth: '3px' }">{{ priorityLabel(task.priority) }}</span>
                </span>
                <span class="self-center text-xs" :class="task.due_bucket === 'overdue' ? 'font-semibold text-red-700 dark:text-red-300' : 'text-muted'">
                  <span class="sr-only">Prazo: </span>{{ task.due_date ? formatDate(task.due_date) : 'Sem prazo' }}
                </span>
              </RouterLink>
            </li>
          </ul>
        </section>

        <nav v-if="result.meta.last_page > 1" class="flex flex-wrap items-center justify-between gap-2 pt-1" aria-label="Páginas de minhas tarefas">
          <span class="text-xs text-muted">Página {{ result.meta.current_page }} de {{ result.meta.last_page }}</span>
          <div class="flex gap-2">
            <button type="button" class="btn-secondary" :disabled="result.meta.current_page <= 1" @click="changePage(result.meta.current_page - 1)"><AppIcon name="chevronLeft" class="h-4 w-4" />Anterior</button>
            <button type="button" class="btn-secondary" :disabled="result.meta.current_page >= result.meta.last_page" @click="changePage(result.meta.current_page + 1)">Próxima<AppIcon name="chevronRight" class="h-4 w-4" /></button>
          </div>
        </nav>
      </template>
    </section>
  </div>
</template>
