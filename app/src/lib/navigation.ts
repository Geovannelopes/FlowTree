/** Primeira página que a conta pode abrir, inclusive sem módulos atribuídos. */
export function defaultAuthenticatedPath(hasModule: (slug: string) => boolean): string {
  if (hasModule('tasks')) return '/projects'
  if (hasModule('users')) return '/users'
  if (hasModule('settings')) return '/settings'
  return '/profile'
}
