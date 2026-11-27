import assert from 'node:assert/strict'
import { test } from 'node:test'
import { hasCardFilters, selectBoardCards, type BoardFilters } from '../src/lib/board.ts'
import type { Card, User } from '../src/types/index.ts'

const empty: BoardFilters = { search: '', assignee: '', priority: '', flag: '', column: '' }
const user = { uuid: 'ana', name: 'Ana' } as User
const base: Card = {
  id: 1, uuid: 'one', project_id: 1, board_column_id: 1, board_column_uuid: 'todo',
  sprint_id: null, sprint_uuid: null, title: 'Revisar permissões', description: 'Validar usuários',
  priority: 'high', due_date: '2026-11-27', started_at: null, completed_at: null,
  position: 0, is_overdue: false, assignee: user,
  flags: [{ id: 1, uuid: 'security', name: 'Segurança', slug: 'security', color: '#123456' }],
}
const cards: Card[] = [base, { ...base, id: 2, uuid: 'two', title: 'Adicionar tabela', description: null, priority: 'urgent', due_date: null, assignee: null, flags: [], board_column_uuid: 'doing' }]

test('busca encontra texto com e sem acento no título e descrição', () => {
  for (const query of ['permissoes', 'USUARIOS', '  permissões  ']) {
    assert.deepEqual(selectBoardCards(cards, { ...empty, search: query }, 'position').map(c => c.uuid), ['one'])
  }
})
test('combina responsável, status, prioridade e etiqueta sem ampliar os resultados', () => {
  const filters = { ...empty, assignee: 'ana', column: 'todo', priority: 'high', flag: 'security' }
  assert.equal(selectBoardCards(cards, filters, 'position').length, 1)
  assert.equal(selectBoardCards(cards, { ...filters, column: 'doing' }, 'position').length, 0)
})
test('sem responsável não inclui tarefas atribuídas', () => {
  assert.deepEqual(selectBoardCards(cards, { ...empty, assignee: 'none' }, 'position').map(c => c.uuid), ['two'])
})
test('ordena prioridade e prazo sem alterar a ordem persistida do Kanban', () => {
  const original = cards.map(c => c.uuid)
  assert.deepEqual(selectBoardCards(cards, empty, 'priority').map(c => c.uuid), ['two', 'one'])
  assert.deepEqual(selectBoardCards(cards, empty, 'due_date').map(c => c.uuid), ['one', 'two'])
  assert.deepEqual(cards.map(c => c.uuid), original)
})
test('ordenação alfabética e responsáveis mantém não atribuídos no final', () => {
  assert.deepEqual(selectBoardCards(cards, empty, 'title').map(c => c.uuid), ['two', 'one'])
  assert.deepEqual(selectBoardCards([...cards].reverse(), empty, 'assignee').map(c => c.uuid), ['one', 'two'])
})
test('limpar filtros restaura todos os cards e espaço em branco não bloqueia arrastar', () => {
  assert.equal(hasCardFilters({ ...empty, search: '  ' }), false)
  assert.equal(hasCardFilters({ ...empty, column: 'doing' }), true)
  assert.deepEqual(selectBoardCards(cards, empty, 'position'), cards)
  assert.notEqual(selectBoardCards(cards, empty, 'position'), cards)
})
