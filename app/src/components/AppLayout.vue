<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useTheme } from '@/composables/useTheme'
import AppSidebar from '@/components/AppSidebar.vue'
import AppIcon from '@/components/AppIcon.vue'
import UserAvatar from '@/components/UserAvatar.vue'
import NotificationBell from '@/components/NotificationBell.vue'

const COLLAPSE_KEY = 'flowtree_sidebar_collapsed'
const route = useRoute()
const auth = useAuthStore()
const { theme, toggle: toggleTheme } = useTheme()
const collapsed = ref(localStorage.getItem(COLLAPSE_KEY) === '1')
const drawerOpen = ref(false)
const isMobile = ref(window.innerWidth < 1024)
const menuButton = ref<HTMLButtonElement | null>(null)
const mobileDrawer = ref<HTMLDivElement | null>(null)

function onResize() {
  isMobile.value = window.innerWidth < 1024
  if (!isMobile.value) drawerOpen.value = false
}
function onKey(event: KeyboardEvent) {
  if (!drawerOpen.value) return
  if (event.key === 'Escape') {
    drawerOpen.value = false
    menuButton.value?.focus()
  }
  if (event.key === 'Tab') {
    const targets = mobileDrawer.value?.querySelectorAll<HTMLElement>('button:not(:disabled), a[href], input:not(:disabled)')
    if (!targets?.length) return
    const first = targets[0]
    const last = targets[targets.length - 1]
    if (event.shiftKey && document.activeElement === first) {
      event.preventDefault()
      last?.focus()
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault()
      first?.focus()
    }
  }
}
onMounted(() => {
  window.addEventListener('resize', onResize)
  window.addEventListener('keydown', onKey)
})
onBeforeUnmount(() => {
  window.removeEventListener('resize', onResize)
  window.removeEventListener('keydown', onKey)
})
function toggleCollapsed() {
  if (isMobile.value) {
    drawerOpen.value = !drawerOpen.value
    return
  }
  collapsed.value = !collapsed.value
  localStorage.setItem(COLLAPSE_KEY, collapsed.value ? '1' : '0')
}
watch(() => route.fullPath, () => (drawerOpen.value = false))
watch(drawerOpen, (open) => {
  if (open) requestAnimationFrame(() => mobileDrawer.value?.querySelector<HTMLButtonElement>('button')?.focus())
})
const fluid = computed(() => route.meta.fluid === true)
const title = computed(() => route.meta.title as string | undefined)
</script>

<template>
  <div class="flex h-full flex-col overflow-hidden bg-canvas">
    <header :inert="drawerOpen" class="relative z-30 flex h-14 shrink-0 items-center gap-3 border-b border-border bg-brand-100/65 px-3 dark:bg-brand-900/70 sm:px-5">
      <button ref="menuButton" class="flex h-9 w-9 items-center justify-center rounded-md text-muted hover:bg-surface/60 lg:hidden" aria-label="Abrir menu" :aria-expanded="drawerOpen" aria-controls="mobile-navigation" @click="drawerOpen = true"><AppIcon name="menu" class="h-5 w-5" /></button>
      <div class="flex shrink-0 items-center gap-2">
        <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-brand-500 text-white"><AppIcon name="tree" class="h-5 w-5" /></span>
        <span class="text-base font-extrabold tracking-tight text-content">FlowTree</span>
        <span class="hidden rounded bg-surface/65 px-1.5 py-0.5 text-xs font-semibold text-muted sm:inline">2.0</span>
      </div>
      <span v-if="title" class="hidden min-w-0 truncate border-l border-border pl-4 text-sm text-muted sm:block">{{ title }}</span>
      <div class="ml-auto flex items-center gap-1 sm:gap-2">
        <button class="flex h-9 w-9 items-center justify-center rounded-md text-muted hover:bg-surface/60 hover:text-content" :aria-label="theme === 'dark' ? 'Ativar tema claro' : 'Ativar tema escuro'" :title="theme === 'dark' ? 'Tema claro' : 'Tema escuro'" @click="toggleTheme"><AppIcon :name="theme === 'dark' ? 'sun' : 'moon'" class="h-4 w-4" /></button>
        <NotificationBell collapsed />
        <RouterLink :to="{ name: 'profile' }" class="ml-1 rounded-full focus-visible:outline-offset-4" aria-label="Abrir meu perfil"><UserAvatar v-if="auth.user" :name="auth.user.name" :src="auth.user.avatar_url" :size="30" /></RouterLink>
      </div>
    </header>

    <div class="flex min-h-0 flex-1">
      <div class="hidden h-full shrink-0 lg:block"><AppSidebar :collapsed="collapsed" :mobile="false" @toggle="toggleCollapsed" /></div>
      <div v-if="drawerOpen" id="mobile-navigation" class="fixed inset-0 z-40 lg:hidden" role="dialog" aria-modal="true" aria-label="Menu de navegação">
        <div class="absolute inset-0 bg-black/40" @click="drawerOpen = false" />
        <div ref="mobileDrawer" class="absolute inset-y-0 left-0 shadow-xl"><AppSidebar :collapsed="false" :mobile="true" @toggle="drawerOpen = false" @navigate="drawerOpen = false" /></div>
      </div>
      <main :inert="drawerOpen" class="min-h-0 min-w-0 flex-1 bg-surface" :class="fluid ? 'flex flex-col overflow-hidden px-4 py-5 sm:px-7' : 'overflow-y-auto px-4 py-6 sm:px-8'">
        <div :class="fluid ? 'flex min-h-0 flex-1 flex-col' : 'mx-auto w-full max-w-7xl'"><slot /></div>
      </main>
    </div>
  </div>
</template>
