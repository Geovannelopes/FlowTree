<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useProjectsStore } from '@/stores/projects'
import { navigation } from '@/config/navigation'
import AppIcon from '@/components/AppIcon.vue'
import UserAvatar from '@/components/UserAvatar.vue'

const props = defineProps<{ collapsed: boolean; mobile: boolean }>()
const emit = defineEmits<{ toggle: []; navigate: [] }>()
const auth = useAuthStore()
const projects = useProjectsStore()
const route = useRoute()
const router = useRouter()
const search = ref('')
const rail = computed(() => props.collapsed && !props.mobile)
const groups = computed(() => navigation.filter((g) => !g.module || auth.hasModule(g.module)))
const visibleProjects = computed(() => {
  const query = search.value.trim().toLocaleLowerCase('pt-BR')
  return projects.projects.filter((project) => project.name.toLocaleLowerCase('pt-BR').includes(query))
})

watch(() => [auth.user?.uuid, auth.hasModule('tasks')] as const, ([, allowed]) => {
  search.value = ''
  if (allowed) void projects.load()
}, { immediate: true })

function isActive(prefix?: string) {
  return !!prefix && route.path.startsWith(prefix)
}
function isProjectActive(uuid: string) {
  return route.name === 'board' && route.params.uuid === uuid
}
async function logout() {
  await auth.logout()
  await router.push({ name: 'login' })
}
</script>

<template>
  <aside class="app-sidebar flex h-full flex-col border-r border-border bg-surface-2/45 text-content transition-[width] duration-200" :class="rail ? 'w-[68px]' : 'w-60'">
    <div class="flex h-14 shrink-0 items-center gap-2 px-4">
      <span v-if="!rail" class="flex-1 text-xs font-semibold uppercase tracking-wider text-muted">Seu espaço de trabalho</span>
      <button class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-muted hover:bg-surface-2 hover:text-content" :aria-label="mobile ? 'Fechar menu' : collapsed ? 'Expandir menu' : 'Recolher menu'" @click="emit('toggle')">
        <AppIcon :name="mobile ? 'close' : collapsed ? 'chevronRight' : 'chevronLeft'" class="h-4 w-4" />
      </button>
    </div>

    <nav class="min-h-0 flex-1 overflow-y-auto px-3 pb-4" aria-label="Navegação principal">
      <template v-for="g in groups" :key="g.key">
        <div :class="g.key === 'tasks' ? '' : 'mt-6'">
          <p v-if="!rail && g.key !== 'tasks'" class="mb-2 px-2 text-xs font-semibold text-muted">{{ g.label }}</p>
          <RouterLink v-for="item in g.items" :key="item.label" :to="item.to" class="flex min-h-10 items-center gap-2.5 rounded-md px-2.5 py-2 text-sm transition" :class="[isActive(item.matchPrefix) && route.name !== 'board' ? 'bg-brand-100 text-brand-800 dark:bg-brand-800 dark:text-brand-100' : 'text-muted hover:bg-surface-2 hover:text-content', rail ? 'justify-center' : '']" :title="rail ? item.label : undefined" @click="emit('navigate')">
            <AppIcon :name="item.icon" class="h-4 w-4 shrink-0" />
            <span v-if="!rail" class="truncate">{{ item.label }}</span>
          </RouterLink>
        </div>

        <template v-if="g.key === 'tasks'">
          <div v-if="projects.favoriteProjects.length && !rail" class="mt-5">
            <p class="mb-2 flex items-center gap-2 px-2 text-xs font-semibold text-muted"><span aria-hidden="true">☆</span> Favoritos</p>
            <RouterLink v-for="project in projects.favoriteProjects" :key="project.uuid" :to="{ name: 'board', params: { uuid: project.uuid } }" class="mb-0.5 flex min-h-9 items-center gap-2.5 rounded-md px-2.5 py-2 text-sm" :class="isProjectActive(project.uuid) ? 'bg-brand-100 text-brand-800 dark:bg-brand-800 dark:text-brand-100' : 'text-muted hover:bg-surface-2 hover:text-content'" @click="emit('navigate')">
              <span class="h-2.5 w-2.5 shrink-0 rounded-sm" :style="{ backgroundColor: project.color }" />
              <span class="truncate">{{ project.name }}</span>
            </RouterLink>
          </div>

          <div class="mt-5">
            <div v-if="!rail" class="mb-2 flex items-center justify-between px-2">
              <p class="text-xs font-semibold text-muted">Projetos</p>
              <span class="text-xs text-subtle">{{ projects.projects.length }}</span>
            </div>
            <label v-if="!rail && projects.projects.length > 3" class="relative mb-2 block">
              <AppIcon name="search" class="pointer-events-none absolute left-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-subtle" />
              <input v-model="search" type="search" class="input py-1.5 pl-8 text-xs" placeholder="Encontrar projeto" aria-label="Buscar projeto no menu" />
            </label>
            <p v-if="projects.loading && !projects.loaded && !rail" class="px-2 py-2 text-xs text-muted">Carregando projetos…</p>
            <div v-else-if="projects.error && !rail" class="space-y-1 px-2 py-2">
              <p class="text-xs text-muted">{{ projects.error }}</p>
              <button class="text-xs font-semibold text-brand-500 hover:underline dark:text-brand-200" @click="projects.load(true)">Tentar novamente</button>
            </div>
            <p v-else-if="!visibleProjects.length && !rail" class="px-2 py-2 text-xs text-muted">{{ search ? 'Nenhum projeto encontrado.' : 'Seus projetos aparecerão aqui.' }}</p>
            <div v-for="project in visibleProjects" :key="project.uuid" class="group mb-0.5 flex items-center rounded-md" :class="isProjectActive(project.uuid) ? 'bg-brand-100 text-brand-800 dark:bg-brand-800 dark:text-brand-100' : 'text-muted hover:bg-surface-2 hover:text-content'">
              <RouterLink :to="{ name: 'board', params: { uuid: project.uuid } }" class="flex min-h-10 min-w-0 flex-1 items-center gap-2.5 px-2.5 py-2 text-sm" :class="{ 'justify-center': rail }" :title="project.name" @click="emit('navigate')">
                <AppIcon name="board" class="h-4 w-4 shrink-0" :style="{ color: project.color }" />
                <span v-if="!rail" class="truncate">{{ project.name }}</span>
              </RouterLink>
              <button v-if="!rail" class="mr-1 flex h-8 w-8 shrink-0 items-center justify-center rounded text-base hover:bg-surface/70" :class="projects.isFavorite(project.uuid) ? 'text-brand-500 dark:text-brand-200' : 'text-subtle'" :aria-label="`${projects.isFavorite(project.uuid) ? 'Remover' : 'Adicionar'} ${project.name} ${projects.isFavorite(project.uuid) ? 'dos' : 'aos'} favoritos`" :aria-pressed="projects.isFavorite(project.uuid)" @click="projects.toggleFavorite(project.uuid)">{{ projects.isFavorite(project.uuid) ? '★' : '☆' }}</button>
            </div>
          </div>
        </template>
      </template>
    </nav>

    <div class="shrink-0 border-t border-border px-3 py-3">
      <RouterLink :to="{ name: 'profile' }" class="flex min-h-10 items-center gap-2.5 rounded-md px-2 py-2 text-sm hover:bg-surface-2" :class="[rail ? 'justify-center' : '', route.name === 'profile' ? 'bg-surface-2' : '']" :title="rail ? 'Meu perfil' : undefined" @click="emit('navigate')">
        <UserAvatar v-if="auth.user" :name="auth.user.name" :src="auth.user.avatar_url" :size="28" />
        <span v-if="!rail && auth.user" class="min-w-0 flex-1"><span class="block truncate font-semibold">{{ auth.user.name }}</span><span class="block truncate text-xs text-muted">{{ auth.user.position ?? 'Meu perfil' }}</span></span>
      </RouterLink>
      <button class="mt-1 flex min-h-9 w-full items-center gap-2.5 rounded-md px-2 py-2 text-sm text-muted hover:bg-surface-2 hover:text-content" :class="{ 'justify-center': rail }" aria-label="Sair da conta" :title="rail ? 'Sair' : undefined" @click="logout"><AppIcon name="logout" class="h-4 w-4" /><span v-if="!rail">Sair</span></button>
    </div>
  </aside>
</template>
