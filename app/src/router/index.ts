import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { defaultAuthenticatedPath } from '@/lib/navigation'

const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/login', name: 'login', component: () => import('@/views/LoginView.vue'), meta: { public: true } },
    {
      path: '/forgot-password',
      name: 'forgot-password',
      component: () => import('@/views/ForgotPasswordView.vue'),
      meta: { public: true },
    },
    {
      path: '/reset-password',
      name: 'reset-password',
      component: () => import('@/views/ResetPasswordView.vue'),
      meta: { public: true },
    },
    { path: '/', redirect: '/projects' },
    {
      path: '/my-tasks',
      name: 'my-tasks',
      component: () => import('@/views/MyTasksView.vue'),
      meta: { module: 'tasks', title: 'Minhas tarefas' },
    },
    {
      path: '/projects',
      name: 'projects',
      component: () => import('@/views/ProjectsView.vue'),
      meta: { module: 'tasks', title: 'Projetos' },
    },
    {
      path: '/projects/:uuid/board',
      name: 'board',
      component: () => import('@/views/BoardView.vue'),
      meta: { module: 'tasks', title: 'Quadro', fluid: true },
    },
    {
      path: '/users',
      name: 'users',
      component: () => import('@/views/UsersView.vue'),
      meta: { module: 'users', title: 'Usuários' },
    },
    {
      path: '/settings',
      name: 'settings',
      component: () => import('@/views/SettingsView.vue'),
      meta: { module: 'settings', title: 'Configurações' },
    },
    {
      path: '/profile',
      name: 'profile',
      component: () => import('@/views/ProfileView.vue'),
      meta: { title: 'Meu perfil' },
    },
    { path: '/:pathMatch(.*)*', redirect: '/projects' },
  ],
})

router.beforeEach(async (to) => {
  const auth = useAuthStore()

  if (!auth.ready) await auth.fetchMe()

  if (to.meta.public) {
    return auth.isAuthenticated && to.name === 'login' ? defaultAuthenticatedPath(auth.hasModule) : true
  }

  if (!auth.isAuthenticated) {
    return { name: 'login', query: { redirect: to.fullPath } }
  }

  const mod = to.meta.module as string | undefined
  if (mod && !auth.hasModule(mod)) {
    return defaultAuthenticatedPath(auth.hasModule)
  }

  return true
})

router.afterEach((to) => {
  const title = to.meta.title as string | undefined
  document.title = title ? `${title} · FlowTree` : 'FlowTree'
})

export default router
