import assert from 'node:assert/strict'
import { test } from 'node:test'
import { defaultAuthenticatedPath } from '../src/lib/navigation.ts'

test('destino de entrada respeita os módulos da conta, inclusive sem tasks', () => {
  for (const [modules, expected] of [
    [['tasks'], '/projects'], [['users'], '/users'], [['settings'], '/settings'],
    [[], '/profile'], [['tasks', 'users', 'settings'], '/projects'],
  ] as [string[], string][]) {
    assert.equal(defaultAuthenticatedPath((slug) => modules.includes(slug)), expected)
  }
})
