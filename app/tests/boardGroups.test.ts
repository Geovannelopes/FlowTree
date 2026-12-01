import assert from 'node:assert/strict'
import { test } from 'node:test'
import { groupTableLanes } from '../src/lib/boardGroups.ts'
import type { BoardColumn, Card, PriorityOption, Sprint, User } from '../src/types/index.ts'
import type { TableLane } from '../src/types/board.ts'

const ana = { uuid: 'ana', name: 'Ana' } as User
const otherAna = { uuid: 'other-ana', name: 'Ana' } as User
const columns = [
  { uuid: 'done', name: 'Concluído', color: '#008800', position: 1 },
  { uuid: 'todo', name: 'Pendente', color: '#000088', position: 0 },
] as BoardColumn[]
const priorities = [
  { slug: 'urgent', name: 'Crítica', color: '#880000', position: 0 },
  { slug: 'low', name: 'Baixa', color: '#888800', position: 1 },
] as PriorityOption[]
const card = (uuid: string, data: Partial<Card> = {}): Card => ({
  uuid, priority: 'low', board_column_uuid: 'todo', assignee: ana, ...data,
} as Card)
const lanes: TableLane[] = [
  { key: 'sprint-1', sprint: { uuid: 'sprint-1', name: 'Sprint 1' } as Sprint, cards: [card('1'), card('2', { assignee: null, priority: 'urgent', board_column_uuid: 'done' })] },
  { key: 'backlog', sprint: null, cards: [card('3'), card('4', { assignee: otherAna })] },
  { key: 'sprint-empty', sprint: { uuid: 'sprint-empty' } as Sprint, cards: [] },
]

test('modo sprint mantém sprints vazias, backlog e identidade das tarefas', () => {
  assert.equal(groupTableLanes(lanes, 'sprint', columns, priorities), lanes)
})

test('agrupa responsáveis por UUID entre sprints e deixa não atribuídos ao final sem mutar o quadro', () => {
  const before = JSON.stringify(lanes)
  const groups = groupTableLanes(lanes, 'assignee', columns, priorities)
  assert.deepEqual(groups.map((g) => g.key), ['assignee:ana', 'assignee:other-ana', 'assignee:none'])
  assert.deepEqual(groups.map((g) => g.cards.map((c) => c.uuid)), [['1', '3'], ['4'], ['2']])
  assert.equal(groups.at(-1)?.label, 'Sem responsável')
  assert.equal(groups[0]?.cards[0], lanes[0]?.cards[0])
  assert.equal(groups[0]?.sprint, null)
  assert.equal(JSON.stringify(lanes), before)
})

test('status respeita a posição das colunas e conserva as tarefas com metadados ausentes', () => {
  const groups = groupTableLanes([...lanes, { key: 'extra', sprint: null, cards: [card('unknown', { board_column_uuid: 'removed' })] }], 'status', columns, priorities)
  assert.deepEqual(groups.map((g) => g.key), ['status:todo', 'status:done', 'status:removed'])
  assert.equal(groups[0]?.label, 'Pendente')
  assert.equal(groups[0]?.color, '#000088')
  assert.equal(groups[2]?.cards[0]?.uuid, 'unknown')
})

test('prioridades usam nomes e cores configurados, agrupam só as tarefas filtradas e não criam grupos vazios', () => {
  const groups = groupTableLanes(lanes, 'priority', columns, priorities)
  assert.deepEqual(groups.map((g) => g.key), ['priority:urgent', 'priority:low'])
  assert.equal(groups[0]?.label, 'Crítica')
  assert.equal(groups[0]?.color, '#880000')
  const filtered = lanes.map((lane) => ({ ...lane, cards: lane.cards.filter((c) => c.priority === 'urgent') }))
  assert.deepEqual(groupTableLanes(filtered, 'priority', columns, priorities).map((g) => g.cards.map((c) => c.uuid)), [['2']])
  assert.deepEqual(groupTableLanes([], 'priority', columns, priorities), [])
})
