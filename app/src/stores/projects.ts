import { computed, ref, watch } from 'vue'
import { defineStore } from 'pinia'
import { api, errorMessage } from '@/lib/api'
import { useAuthStore } from '@/stores/auth'
import type { Project, Wrapped } from '@/types'

/** Projetos ativos da navegação. Favoritos são preferências locais por usuário. */
export const useProjectsStore = defineStore('projects', () => {
  const auth = useAuthStore()
  const projects = ref<Project[]>([])
  const favorites = ref<string[]>([])
  const loading = ref(false)
  const loaded = ref(false)
  const error = ref('')
  let requestVersion = 0
  let pending: Promise<void> | null = null

  const storageKey = () => auth.user ? `flowtree_favorites_${auth.user.uuid}` : null

  function readFavorites(): string[] {
    try {
      const key = storageKey()
      const saved: unknown = key ? JSON.parse(localStorage.getItem(key) ?? '[]') : []
      return Array.isArray(saved) ? saved.filter((value): value is string => typeof value === 'string') : []
    } catch {
      return []
    }
  }

  function reset() {
    requestVersion++
    projects.value = []
    favorites.value = readFavorites()
    loaded.value = false
    loading.value = false
    error.value = ''
    pending = null
  }
  watch(() => auth.user?.uuid, reset, { immediate: true })

  function replaceActive(items: Project[]) {
    projects.value = items.filter((project) => !project.is_archived)
      .slice().sort((a, b) => a.name.localeCompare(b.name, 'pt-BR'))
    loaded.value = true
    error.value = ''
  }

  async function load(force = false): Promise<void> {
    if (!auth.hasModule('tasks')) return
    if (!force && loaded.value) return
    if (!force && pending) return pending
    const version = ++requestVersion
    loading.value = true
    error.value = ''
    const request = (async () => {
      try {
        const { data } = await api.get<Wrapped<Project[]>>('/projects', { params: { archived: 0 } })
        if (version === requestVersion) replaceActive(data.data)
      } catch (e) {
        if (version === requestVersion) error.value = errorMessage(e, 'Não foi possível carregar os projetos.')
      } finally {
        if (version === requestVersion) {
          loading.value = false
          pending = null
        }
      }
    })()
    pending = request
    return request
  }

  function isFavorite(uuid: string): boolean {
    return favorites.value.includes(uuid)
  }
  function toggleFavorite(uuid: string) {
    favorites.value = isFavorite(uuid)
      ? favorites.value.filter((item) => item !== uuid)
      : [...favorites.value, uuid]
    try {
      const key = storageKey()
      if (key) localStorage.setItem(key, JSON.stringify(favorites.value))
    } catch {
      // O menu continua utilizável mesmo quando o navegador bloqueia storage.
    }
  }
  const favoriteProjects = computed(() => projects.value.filter((project) => isFavorite(project.uuid)))
  return { projects, favorites, favoriteProjects, loading, loaded, error, load, replaceActive, toggleFavorite, isFavorite, reset }
})
