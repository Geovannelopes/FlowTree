<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useNotificationsStore } from '@/stores/notifications'
import { errorMessage } from '@/lib/api'
import { timeAgo } from '@/lib/format'
import type { AppNotification } from '@/types'
import AppIcon from '@/components/AppIcon.vue'

const props = withDefaults(defineProps<{ collapsed?: boolean }>(), { collapsed: false })
const emit = defineEmits<{ navigate: [] }>()

const notifications = useNotificationsStore()
const router = useRouter()
const open = ref(false)
const error = ref('')
const root = ref<HTMLElement | null>(null)
const trigger = ref<HTMLButtonElement | null>(null)

async function toggle() {
  open.value = !open.value
  if (open.value) await load()
}

async function load() {
  error.value = ''
  try {
    await notifications.fetchList()
  } catch (e) {
    error.value = errorMessage(e, 'Falha ao carregar as notificações.')
  }
}

async function markAllRead() {
  try {
    await notifications.markAllRead()
  } catch (e) {
    error.value = errorMessage(e, 'Não foi possível marcar as notificações como lidas.')
  }
}

function describe(n: AppNotification): string {
  if (n.type === 'card_assigned') return `${n.data.actor_name} atribuiu “${n.data.card_title}” a você`
  if (n.type === 'card_mentioned') return `${n.data.actor_name} mencionou você em “${n.data.card_title}”`
  return `${n.data.actor_name} comentou em “${n.data.card_title}”`
}

async function openNotification(n: AppNotification) {
  if (!n.read) {
    try {
      await notifications.markRead(n.id)
    } catch {
      // segue navegando
    }
  }
  open.value = false
  emit('navigate')
  await router.push({ name: 'board', params: { uuid: n.data.project_uuid }, query: {
    card: n.data.card_uuid,
    tab: n.type === 'card_mentioned' || n.type === 'card_commented' ? 'comments' : undefined,
  } })
}

function onClickOutside(e: MouseEvent) {
  if (root.value && !root.value.contains(e.target as Node)) open.value = false
}
function onKey(e: KeyboardEvent) {
  if (e.key === 'Escape' && open.value) {
    open.value = false
    trigger.value?.focus()
  }
}
onMounted(() => {
  document.addEventListener('mousedown', onClickOutside)
  document.addEventListener('keydown', onKey)
})
onBeforeUnmount(() => {
  document.removeEventListener('mousedown', onClickOutside)
  document.removeEventListener('keydown', onKey)
})
</script>

<template>
  <div ref="root" class="relative">
    <button
      ref="trigger"
      class="flex min-h-9 items-center gap-3 rounded-md text-sm text-muted hover:bg-surface/60 hover:text-content"
      :class="props.collapsed ? 'w-9 justify-center' : 'w-full px-3 py-2'"
      aria-label="Notificações"
      :aria-expanded="open"
      aria-controls="notification-popover"
      @click="toggle"
    >
      <span class="relative">
        <AppIcon name="bell" class="h-5 w-5" />
        <span
          v-if="notifications.hasUnread"
          class="absolute -right-1.5 -top-1.5 inline-flex min-w-[16px] items-center justify-center rounded-full bg-amber px-1 text-[10px] font-bold text-white"
        >
          {{ notifications.unread > 99 ? '99+' : notifications.unread }}
        </span>
      </span>
      <span v-if="!props.collapsed" class="flex-1 text-left">Notificações</span>
    </button>

    <div
      v-if="open"
      id="notification-popover"
      class="panel fixed left-3 right-3 top-16 z-50 overflow-hidden text-content shadow-lg sm:absolute sm:left-auto sm:right-0 sm:top-full sm:mt-2 sm:w-96"
      role="region"
      aria-label="Notificações recentes"
    >
      <div class="flex items-center justify-between border-b border-border px-4 py-2.5">
        <span class="text-sm font-semibold">Notificações</span>
        <button v-if="notifications.hasUnread" class="text-xs font-medium text-brand-500 hover:underline dark:text-brand-200" @click="markAllRead">
          Marcar todas como lidas
        </button>
      </div>
      <div class="max-h-[min(60dvh,24rem)] overflow-y-auto">
        <div v-if="error" class="space-y-2 px-4 py-4" role="alert"><p class="text-sm text-muted">{{ error }}</p><button class="text-sm font-semibold text-brand-500 hover:underline dark:text-brand-200" @click="load">Tentar novamente</button></div>
        <p v-if="notifications.loading && !notifications.items.length" class="px-4 py-6 text-center text-sm text-muted">Carregando…</p>
        <p v-else-if="!notifications.items.length && !error" class="px-4 py-6 text-center text-sm text-muted">Nenhuma notificação.</p>
        <button
          v-for="n in notifications.items"
          :key="n.id"
          class="flex w-full items-start gap-3 border-b border-border px-4 py-3 text-left hover:bg-surface-2"
          :class="{ 'bg-brand-50/60 dark:bg-brand-900/30': !n.read }"
          @click="openNotification(n)"
        >
          <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full" :class="n.read ? 'bg-transparent' : 'bg-brand-500'" />
          <span class="min-w-0 flex-1">
            <span class="block text-sm text-content">{{ describe(n) }}</span>
            <span v-if="n.data.comment_excerpt" class="mt-0.5 block truncate text-xs text-muted">“{{ n.data.comment_excerpt }}”</span>
            <span class="mt-0.5 block text-[11px] text-subtle">{{ n.data.project_name }} · {{ timeAgo(n.created_at) }}</span>
          </span>
        </button>
      </div>
    </div>
  </div>
</template>
