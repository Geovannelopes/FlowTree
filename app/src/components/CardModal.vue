<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { api, errorMessage, fieldErrors } from '@/lib/api'
import { useAuthStore } from '@/stores/auth'
import { useMetaStore } from '@/stores/meta'
import { useToastStore } from '@/stores/toast'
import { formatBytes, formatDateTime, timeAgo } from '@/lib/format'
import type { Attachment, BoardColumn, Card, Comment, MentionUser, Priority, Sprint, Wrapped } from '@/types'
import AppModal from '@/components/AppModal.vue'
import AppIcon from '@/components/AppIcon.vue'
import AppSelect, { type SelectOption } from '@/components/AppSelect.vue'
import UserAvatar from '@/components/UserAvatar.vue'
import CardChecklist from '@/components/CardChecklist.vue'
import MentionInput from '@/components/MentionInput.vue'
import CommentBody from '@/components/CommentBody.vue'

const props = defineProps<{
  projectUuid: string
  columns: BoardColumn[]
  sprints: Sprint[]
  card: Card | null
  defaultColumnUuid: string
  defaultSprintUuid: string | null
  initialTab?: 'details' | 'comments'
}>()
const emit = defineEmits<{ close: []; saved: []; duplicate: [card: Card]; 'checklist-changed': [] }>()

const auth = useAuthStore()
const meta = useMetaStore()
const toast = useToastStore()

type Tab = 'details' | 'checklist' | 'comments' | 'attachments' | 'activity'
const tab = ref<Tab>('details')
const tabs: [Tab, string][] = [['details', 'Detalhes'], ['checklist', 'Checklist'], ['comments', 'Comentários'], ['attachments', 'Anexos'], ['activity', 'Atividade']]
const isEdit = computed(() => !!props.card)

async function navigateTabs(event: KeyboardEvent) {
  if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return
  event.preventDefault()
  const index = tabs.findIndex(([key]) => key === tab.value)
  const next = event.key === 'Home' ? 0 : event.key === 'End' ? tabs.length - 1
    : (index + (event.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length
  tab.value = tabs[next][0]
  await nextTick()
  document.getElementById(`task-tab-${tab.value}`)?.focus()
}

// Card completo (com comentários/anexos/movimentos) carregado ao abrir em edição.
const full = ref<Card | null>(null)
const loadingFull = ref(false)
const loadFullError = ref('')
let fullRequest = 0
let disposed = false

const title = ref(props.card?.title ?? '')
const description = ref(props.card?.description ?? '')
const columnUuid = ref(props.card?.board_column_uuid ?? props.defaultColumnUuid)
const sprintUuid = ref<string>(props.card?.sprint_uuid ?? props.defaultSprintUuid ?? '')
const assigneeUuid = ref<string>(props.card?.assignee?.uuid ?? '')
const priority = ref<Priority>(props.card?.priority ?? 'medium')
const dueDate = ref(props.card?.due_date ?? '')
const flagUuids = ref<string[]>((props.card?.flags ?? []).map((f) => f.uuid))
const saving = ref(false)
const errors = ref<Record<string, string>>({})
const deleting = ref(false)
const deletingBusy = ref(false)

const columnOptions = computed<SelectOption[]>(() => props.columns.map((c) => ({ value: c.uuid, label: c.name })))
const sprintOptions = computed<SelectOption[]>(() => [
  { value: '', label: 'Backlog (sem sprint)' },
  ...props.sprints.filter((s) => s.status !== 'completed' || s.uuid === sprintUuid.value).map((s) => ({ value: s.uuid, label: `${s.name}${s.status === 'active' ? ' · ativa' : ''}` })),
])
const assigneeOptions = computed<SelectOption[]>(() => [
  { value: '', label: 'Sem responsável' },
  ...meta.assignees.map((u) => ({ value: u.uuid, label: u.name })),
])
const priorityOptions = computed<SelectOption[]>(() => meta.priorities.map((p) => ({ value: p.slug, label: p.name })))

function toggleFlag(uuid: string) {
  const i = flagUuids.value.indexOf(uuid)
  if (i === -1) flagUuids.value.push(uuid)
  else flagUuids.value.splice(i, 1)
}

async function loadFull() {
  if (!props.card) return
  const uuid = props.card.uuid
  const request = ++fullRequest
  loadingFull.value = true
  loadFullError.value = ''
  try {
    const { data } = await api.get<Wrapped<Card>>(`/cards/${uuid}`)
    if (request === fullRequest && props.card?.uuid === uuid) full.value = data.data
  } catch (e) {
    if (request === fullRequest) loadFullError.value = errorMessage(e, 'Falha ao carregar os detalhes da tarefa.')
  } finally {
    if (request === fullRequest) loadingFull.value = false
  }
}

async function submit() {
  if (saving.value) return
  saving.value = true
  errors.value = {}
  const payload = {
    title: title.value.trim(),
    description: description.value || null,
    board_column_uuid: columnUuid.value,
    sprint_uuid: sprintUuid.value || null,
    assignee_uuid: assigneeUuid.value || null,
    priority: priority.value,
    due_date: dueDate.value || null,
    flag_uuids: flagUuids.value,
  }
  try {
    if (isEdit.value) await api.put(`/cards/${props.card!.uuid}`, payload)
    else await api.post(`/projects/${props.projectUuid}/cards`, payload)
    toast.success(isEdit.value ? 'Tarefa atualizada.' : 'Tarefa criada.')
    emit('saved')
  } catch (e) {
    errors.value = fieldErrors(e)
    toast.error(errorMessage(e, 'Falha ao salvar a tarefa.'))
  } finally {
    saving.value = false
  }
}

async function confirmDelete() {
  if (!props.card) return
  deletingBusy.value = true
  try {
    await api.delete(`/cards/${props.card.uuid}`)
    toast.success('Tarefa excluída.')
    emit('saved')
  } catch (e) {
    toast.error(errorMessage(e, 'Falha ao excluir a tarefa.'))
  } finally {
    deletingBusy.value = false
    deleting.value = false
  }
}

// --- Comentários ---
const commentBody = ref('')
const sendingComment = ref(false)
const commentsReady = computed(() => !!full.value && !loadingFull.value && !loadFullError.value)
const editingComment = ref<Comment | null>(null)
const editingBody = ref('')
const savingComment = ref(false)
const removingComment = ref<string | null>(null)
const mentionableUsers = ref<MentionUser[]>([])
const loadingMentionUsers = ref(false)
const mentionUsersError = ref('')
let mentionRequest = 0

async function loadMentionUsers() {
  const projectUuid = props.projectUuid
  const request = ++mentionRequest
  loadingMentionUsers.value = true
  mentionUsersError.value = ''
  try {
    const { data } = await api.get<Wrapped<MentionUser[]>>(`/projects/${projectUuid}/mentionable-users`)
    if (!disposed && request === mentionRequest) mentionableUsers.value = data.data
  } catch (e) {
    if (!disposed && request === mentionRequest) mentionUsersError.value = errorMessage(e, 'Não foi possível carregar as pessoas para mencionar.')
  } finally {
    if (!disposed && request === mentionRequest) loadingMentionUsers.value = false
  }
}

function isCurrentCard(uuid: string) { return !disposed && props.card?.uuid === uuid }

function canManage(c: Comment): boolean {
  return auth.isAdmin || c.user?.uuid === auth.user?.uuid
}

async function sendComment() {
  if (!props.card || !commentsReady.value || !commentBody.value.trim() || sendingComment.value) return
  const cardUuid = props.card.uuid
  sendingComment.value = true
  try {
    const { data } = await api.post<Wrapped<Comment>>(`/cards/${cardUuid}/comments`, { body: commentBody.value.trim() })
    if (!isCurrentCard(cardUuid)) return
    commentBody.value = ''
    if (full.value) {
      full.value.comments = [data.data, ...(full.value.comments ?? [])]
      full.value.comments_count = (full.value.comments_count ?? 0) + 1
    }
  } catch (e) {
    if (isCurrentCard(cardUuid)) toast.error(errorMessage(e, 'Falha ao comentar.'))
  } finally {
    if (isCurrentCard(cardUuid)) sendingComment.value = false
  }
}

async function saveComment() {
  if (!editingComment.value || !props.card || !commentsReady.value || !editingBody.value.trim() || savingComment.value) return
  const cardUuid = props.card.uuid
  const commentUuid = editingComment.value.uuid
  savingComment.value = true
  try {
    const { data } = await api.put<Wrapped<Comment>>(`/comments/${commentUuid}`, { body: editingBody.value.trim() })
    if (!isCurrentCard(cardUuid)) return
    if (full.value?.comments) {
      const i = full.value.comments.findIndex((c) => c.uuid === data.data.uuid)
      if (i !== -1) full.value.comments[i] = data.data
    }
    editingComment.value = null
  } catch (e) {
    if (isCurrentCard(cardUuid)) toast.error(errorMessage(e, 'Falha ao editar o comentário.'))
  } finally {
    if (isCurrentCard(cardUuid)) savingComment.value = false
  }
}

async function removeComment(c: Comment) {
  if (!props.card || !commentsReady.value || removingComment.value || savingComment.value) return
  const cardUuid = props.card.uuid
  removingComment.value = c.uuid
  try {
    await api.delete(`/comments/${c.uuid}`)
    if (isCurrentCard(cardUuid) && full.value?.comments) {
      full.value.comments = full.value.comments.filter((x) => x.uuid !== c.uuid)
      full.value.comments_count = full.value.comments.length
      if (editingComment.value?.uuid === c.uuid) editingComment.value = null
    }
  } catch (e) {
    if (isCurrentCard(cardUuid)) toast.error(errorMessage(e, 'Falha ao excluir o comentário.'))
  } finally {
    if (isCurrentCard(cardUuid)) removingComment.value = null
  }
}

// --- Anexos ---
const fileInput = ref<HTMLInputElement | null>(null)
const uploading = ref(false)

function isImage(a: Attachment): boolean {
  return a.mime_type.startsWith('image/')
}

async function upload(e: Event) {
  const files = (e.target as HTMLInputElement).files
  if (!files?.length || !props.card) return
  uploading.value = true
  try {
    for (const file of Array.from(files)) {
      const form = new FormData()
      form.append('file', file)
      const { data } = await api.post<Wrapped<Attachment>>(`/cards/${props.card.uuid}/attachments`, form)
      if (full.value) full.value.attachments = [data.data, ...(full.value.attachments ?? [])]
    }
    toast.success('Anexo enviado.')
  } catch (err) {
    toast.error(errorMessage(err, 'Falha ao enviar o anexo.'))
  } finally {
    uploading.value = false
    if (fileInput.value) fileInput.value.value = ''
  }
}

async function removeAttachment(a: Attachment) {
  try {
    await api.delete(`/attachments/${a.uuid}`)
    if (full.value?.attachments) full.value.attachments = full.value.attachments.filter((x) => x.uuid !== a.uuid)
  } catch (e) {
    toast.error(errorMessage(e, 'Falha ao remover o anexo.'))
  }
}

// A troca do item selecionado não deve manter formulário ou atividade do anterior.
watch(() => `${props.card?.uuid ?? ''}:${props.defaultColumnUuid}:${props.defaultSprintUuid ?? ''}`, () => {
  fullRequest++
  full.value = null
  loadingFull.value = false
  loadFullError.value = ''
  tab.value = props.initialTab ?? 'details'
  title.value = props.card?.title ?? ''
  description.value = props.card?.description ?? ''
  columnUuid.value = props.card?.board_column_uuid ?? props.defaultColumnUuid
  sprintUuid.value = props.card?.sprint_uuid ?? props.defaultSprintUuid ?? ''
  assigneeUuid.value = props.card?.assignee?.uuid ?? ''
  priority.value = props.card?.priority ?? 'medium'
  dueDate.value = props.card?.due_date ?? ''
  flagUuids.value = (props.card?.flags ?? []).map((flag) => flag.uuid)
  errors.value = {}
  commentBody.value = ''
  editingComment.value = null
  editingBody.value = ''
  sendingComment.value = false
  savingComment.value = false
  removingComment.value = null
  deleting.value = false
  void loadFull()
}, { immediate: true })

watch(() => props.projectUuid, () => { mentionableUsers.value = []; void loadMentionUsers() }, { immediate: true })
watch(() => props.initialTab, (value) => { if (value) tab.value = value })
onBeforeUnmount(() => { disposed = true; fullRequest++; mentionRequest++ })
</script>

<template>
  <AppModal :title="isEdit ? (card?.title ?? 'Tarefa') : 'Nova tarefa'" :subtitle="card?.created_at ? `Criada ${timeAgo(card.created_at)}` : undefined" variant="drawer" size="lg" @close="emit('close')">
    <!-- Abas (só em edição) -->
    <div v-if="isEdit" class="mb-5 flex flex-wrap gap-1 border-b border-border text-sm" role="tablist" aria-label="Informações da tarefa">
      <button
        v-for="t in tabs"
        :key="t[0]"
        type="button"
        :id="`task-tab-${t[0]}`"
        role="tab"
        :aria-selected="tab === t[0]"
        :aria-controls="`task-panel-${t[0]}`"
        :tabindex="tab === t[0] ? 0 : -1"
        class="min-h-10 border-b-2 px-2 py-2 font-medium transition sm:flex-1"
        :class="tab === t[0] ? 'border-brand-500 text-content' : 'border-transparent text-muted hover:bg-surface-2 hover:text-content'"
        @click="tab = t[0]"
        @keydown="navigateTabs"
      >
        {{ t[1] }}
        <span v-if="t[0] === 'comments' && full?.comments?.length" class="ml-1 text-xs text-subtle">{{ full.comments.length }}</span>
        <span v-if="t[0] === 'attachments' && full?.attachments?.length" class="ml-1 text-xs text-subtle">{{ full.attachments.length }}</span>
      </button>
    </div>

    <div v-if="loadFullError" role="alert" class="mb-4 rounded-lg bg-red-100 p-3 text-sm text-red-800 dark:bg-red-900/40 dark:text-red-200">
      <p>{{ loadFullError }}</p>
      <button type="button" class="mt-2 font-semibold underline" @click="loadFull">Tentar novamente</button>
    </div>

    <!-- Detalhes -->
    <form v-show="tab === 'details'" id="card-form" class="space-y-4" @submit.prevent="submit">
      <div id="task-panel-details" role="tabpanel" :aria-labelledby="isEdit ? 'task-tab-details' : undefined" class="space-y-4">
      <div>
        <label class="label" for="k-title">Título</label>
        <input id="k-title" v-model="title" class="input" required maxlength="255" autofocus placeholder="O que precisa ser feito?" />
        <p v-if="errors.title" class="mt-1 text-xs text-red-700">{{ errors.title }}</p>
      </div>
      <div>
        <label class="label" for="k-desc">Descrição</label>
        <textarea id="k-desc" v-model="description" class="input min-h-[110px]" rows="4" placeholder="Detalhes, critérios de aceite, links…" />
      </div>
      <div class="grid gap-4 sm:grid-cols-2">
        <div>
          <label class="label">Status</label>
          <AppSelect v-model="columnUuid" :options="columnOptions" aria-label="Status" />
          <p v-if="errors.board_column_uuid" class="mt-1 text-xs text-red-700">{{ errors.board_column_uuid }}</p>
        </div>
        <div>
          <label class="label">Sprint</label>
          <AppSelect v-model="sprintUuid" :options="sprintOptions" aria-label="Sprint" />
        </div>
        <div>
          <label class="label">Responsável</label>
          <AppSelect v-model="assigneeUuid" :options="assigneeOptions" aria-label="Responsável" />
        </div>
        <div>
          <label class="label">Prioridade</label>
          <AppSelect v-model="priority" :options="priorityOptions" aria-label="Prioridade" />
        </div>
        <div>
          <label class="label" for="k-due">Prazo</label>
          <input id="k-due" v-model="dueDate" type="date" class="input" />
          <p v-if="errors.due_date" class="mt-1 text-xs text-red-700">{{ errors.due_date }}</p>
        </div>
        <div>
          <label class="label">Etiquetas</label>
          <div class="flex flex-wrap gap-1.5">
            <button
              v-for="f in meta.flags"
              :key="f.uuid"
              type="button"
              class="min-h-9 rounded-md border px-2.5 py-1.5 text-sm font-medium transition"
              :class="flagUuids.includes(f.uuid) ? 'border-transparent text-white' : 'border-border bg-surface text-muted hover:text-content'"
              :style="flagUuids.includes(f.uuid) ? { backgroundColor: f.color } : {}"
              :aria-pressed="flagUuids.includes(f.uuid)"
              @click="toggleFlag(f.uuid)"
            >
              {{ f.name }}
            </button>
            <span v-if="!meta.flags.length" class="text-sm text-muted">Nenhuma etiqueta cadastrada.</span>
          </div>
        </div>
      </div>
      <p v-if="full?.completed_at" class="inline-flex items-center gap-1.5 rounded-xl bg-brand-100 px-3 py-1.5 text-xs font-medium text-brand-700 dark:bg-brand-900/40 dark:text-brand-100">
        <AppIcon name="check" class="h-3.5 w-3.5" />
        Concluído em {{ formatDateTime(full.completed_at) }}
      </p>
      </div>
    </form>

    <div v-if="card" v-show="tab === 'checklist'" id="task-panel-checklist" role="tabpanel" aria-labelledby="task-tab-checklist">
      <CardChecklist :key="card.uuid" :card-uuid="card.uuid" :project-uuid="projectUuid" @changed="emit('checklist-changed')" />
    </div>

    <!-- Comentários -->
    <div v-if="tab === 'comments'" id="task-panel-comments" role="tabpanel" aria-labelledby="task-tab-comments" class="space-y-4">
      <p v-if="mentionUsersError" role="alert" class="rounded-lg bg-surface-2 p-3 text-sm text-muted">{{ mentionUsersError }} <button type="button" class="min-h-9 font-semibold underline" @click="loadMentionUsers">Tentar novamente</button></p>
      <form class="flex gap-2" @submit.prevent="sendComment">
        <UserAvatar v-if="auth.user" :name="auth.user.name" :src="auth.user.avatar_url" :size="32" />
        <div class="min-w-0 flex-1">
          <MentionInput v-model="commentBody" :users="mentionableUsers" :loading="loadingMentionUsers" :disabled="sendingComment || !commentsReady" label="Novo comentário" @submit="sendComment" />
          <div class="mt-2 flex justify-end">
            <button type="submit" class="btn-primary px-3 py-1.5" :disabled="sendingComment || !commentsReady || !commentBody.trim()">
              {{ sendingComment ? 'Enviando…' : 'Comentar' }}
            </button>
          </div>
        </div>
      </form>

      <p v-if="loadingFull" class="text-sm text-muted">Carregando…</p>
      <p v-else-if="!loadFullError && !full?.comments?.length" class="rounded-xl bg-surface-2 px-4 py-6 text-center text-sm text-muted">Nenhum comentário ainda.</p>
      <ul v-else-if="full?.comments?.length" class="space-y-3">
        <li v-for="c in full.comments" :key="c.uuid" class="flex gap-2">
          <UserAvatar :name="c.user?.name ?? 'Usuário'" :src="c.user?.avatar_url" :size="32" />
          <div class="min-w-0 flex-1 rounded-2xl bg-surface-2 px-3.5 py-2.5">
            <div class="flex items-center gap-2 text-xs">
              <span class="font-semibold text-content">{{ c.user?.name ?? 'Usuário removido' }}</span>
              <span class="text-subtle">{{ timeAgo(c.created_at) }}</span>
              <span v-if="canManage(c)" class="ml-auto flex gap-0.5">
                <button type="button" class="min-h-9 min-w-9 rounded p-1 text-subtle hover:text-content" :disabled="savingComment || !!removingComment" aria-label="Editar comentário" @click="editingComment = c; editingBody = c.body">
                  <AppIcon name="edit" class="h-3.5 w-3.5" />
                </button>
                <button type="button" class="min-h-9 min-w-9 rounded p-1 text-subtle hover:text-red-700" :disabled="savingComment || !!removingComment" aria-label="Excluir comentário" @click="removeComment(c)">
                  <AppIcon name="trash" class="h-3.5 w-3.5" />
                </button>
              </span>
            </div>
            <div v-if="editingComment?.uuid === c.uuid" class="mt-2">
              <MentionInput :key="c.uuid" v-model="editingBody" :users="mentionableUsers" :loading="loadingMentionUsers" :disabled="savingComment" label="Editar comentário" @submit="saveComment" />
              <div class="mt-1.5 flex justify-end gap-1">
                <button type="button" class="btn-ghost min-h-9 px-2 py-1 text-xs" :disabled="savingComment" @click="editingComment = null">Cancelar</button>
                <button type="button" class="btn-primary min-h-9 px-2 py-1 text-xs" :disabled="savingComment || !editingBody.trim()" @click="saveComment">{{ savingComment ? 'Salvando…' : 'Salvar' }}</button>
              </div>
            </div>
            <CommentBody v-else class="mt-1" :body="c.body" />
          </div>
        </li>
      </ul>
    </div>

    <!-- Anexos -->
    <div v-if="tab === 'attachments'" id="task-panel-attachments" role="tabpanel" aria-labelledby="task-tab-attachments" class="space-y-4">
      <label
        class="flex cursor-pointer flex-col items-center gap-1 rounded-2xl border-2 border-dashed border-border px-4 py-6 text-center text-sm text-muted hover:border-brand-400 hover:text-content"
        for="k-file"
      >
        <AppIcon name="paperclip" class="h-6 w-6" />
        <span>{{ uploading ? 'Enviando…' : 'Clique para anexar arquivos (até 20 MB cada)' }}</span>
        <input id="k-file" ref="fileInput" type="file" multiple class="hidden" :disabled="uploading" @change="upload" />
      </label>

      <p v-if="loadingFull" class="text-sm text-muted">Carregando…</p>
      <p v-else-if="!loadFullError && !full?.attachments?.length" class="rounded-xl bg-surface-2 px-4 py-6 text-center text-sm text-muted">Nenhum anexo.</p>
      <ul v-else-if="full?.attachments?.length" class="grid gap-2 sm:grid-cols-2">
        <li v-for="a in full.attachments" :key="a.uuid" class="flex items-center gap-3 rounded-2xl border border-border p-2.5">
          <a :href="a.url ?? '#'" target="_blank" rel="noopener" class="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-surface-2 text-subtle">
            <img v-if="isImage(a) && a.url" :src="a.url" :alt="a.filename" class="h-full w-full object-cover" />
            <AppIcon v-else name="paperclip" class="h-5 w-5" />
          </a>
          <div class="min-w-0 flex-1">
            <a :href="a.url ?? '#'" target="_blank" rel="noopener" class="block truncate text-sm font-medium text-content hover:underline">{{ a.filename }}</a>
            <p class="text-xs text-subtle">{{ formatBytes(a.size) }} · {{ a.user?.name ?? '—' }} · {{ timeAgo(a.created_at) }}</p>
          </div>
          <button type="button" class="rounded-lg p-1.5 text-subtle hover:bg-surface-2 hover:text-red-700" aria-label="Remover anexo" @click="removeAttachment(a)">
            <AppIcon name="trash" class="h-4 w-4" />
          </button>
        </li>
      </ul>
    </div>

    <!-- Atividade -->
    <div v-if="tab === 'activity'" id="task-panel-activity" role="tabpanel" aria-labelledby="task-tab-activity">
      <p v-if="loadingFull" class="text-sm text-muted">Carregando…</p>
      <p v-else-if="!loadFullError && !full?.movements?.length" class="rounded-xl bg-surface-2 px-4 py-6 text-center text-sm text-muted">Sem movimentações registradas.</p>
      <ol v-else-if="full?.movements?.length" class="relative ml-3 space-y-4 border-l border-border pl-5">
        <li v-for="m in full.movements" :key="m.id" class="relative text-sm">
          <span class="absolute -left-[27px] top-1 h-3 w-3 rounded-full ring-4 ring-surface" :style="{ backgroundColor: m.to_column.color }" />
          <p class="text-content">
            <span class="font-semibold">{{ m.user?.name ?? 'Sistema' }}</span>
            <template v-if="m.from_column"> moveu de <span class="font-medium">{{ m.from_column.name }}</span> para</template>
            <template v-else> criou o card em</template>
            <span class="font-medium" :style="{ color: m.to_column.color }"> {{ m.to_column.name }}</span>
          </p>
          <p class="text-xs text-subtle">{{ formatDateTime(m.created_at) }}</p>
        </li>
      </ol>
      <div v-if="full" class="mt-5 grid gap-2 rounded-2xl bg-surface-2 p-3 text-xs text-muted sm:grid-cols-3">
        <span>Criado: <strong class="text-content">{{ formatDateTime(full.created_at) }}</strong></span>
        <span>Iniciado: <strong class="text-content">{{ formatDateTime(full.started_at) }}</strong></span>
        <span>Concluído: <strong class="text-content">{{ formatDateTime(full.completed_at) }}</strong></span>
      </div>
    </div>

    <template #footer>
      <button v-if="card" type="button" class="btn-secondary" :disabled="saving || deletingBusy" @click="emit('duplicate', card)">Duplicar tarefa</button>
      <button v-if="isEdit" type="button" class="btn-ghost mr-auto text-red-700" @click="deleting = true">
        <AppIcon name="trash" class="h-4 w-4" />
        Excluir
      </button>
      <button type="button" class="btn-secondary" @click="emit('close')">{{ tab === 'details' ? 'Cancelar' : 'Fechar' }}</button>
      <button v-if="tab === 'details'" type="submit" form="card-form" class="btn-primary" :disabled="saving">{{ saving ? 'Salvando…' : isEdit ? 'Salvar alterações' : 'Criar tarefa' }}</button>
    </template>
  </AppModal>

  <AppModal
    v-if="deleting"
    title="Excluir tarefa"
    size="sm"
    @close="deleting = false"
  >
    <p class="text-sm text-muted">Excluir “{{ card?.title }}”?</p>
    <template #footer>
      <button type="button" class="btn-secondary" :disabled="deletingBusy" @click="deleting = false">Cancelar</button>
      <button type="button" class="btn-danger" :disabled="deletingBusy" @click="confirmDelete">{{ deletingBusy ? 'Excluindo…' : 'Excluir' }}</button>
    </template>
  </AppModal>
</template>
