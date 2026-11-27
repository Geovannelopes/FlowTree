import type { Card } from '../types/index'

export type BoardSort = 'position' | 'title' | 'priority' | 'due_date' | 'assignee'

export interface BoardFilters {
  search: string
  assignee: string
  priority: string
  flag: string
  column: string
}

const priorityOrder = { urgent: 0, high: 1, medium: 2, low: 3 }
const normalize = (value: string) => value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('pt-BR')

export function hasCardFilters(filters: BoardFilters): boolean {
  return Object.values(filters).some((value) => value.trim() !== '')
}

/** A visualização nunca modifica a ordem persistida das células do Kanban. */
export function selectBoardCards(cards: Card[], filters: BoardFilters, sort: BoardSort): Card[] {
  const query = normalize(filters.search.trim())
  const result = cards.filter((card) => {
    if (query && !normalize(`${card.title} ${card.description ?? ''}`).includes(query)) return false
    if (filters.assignee === 'none' && card.assignee) return false
    if (filters.assignee && filters.assignee !== 'none' && card.assignee?.uuid !== filters.assignee) return false
    if (filters.priority && card.priority !== filters.priority) return false
    if (filters.flag && !card.flags.some((flag) => flag.uuid === filters.flag)) return false
    if (filters.column && card.board_column_uuid !== filters.column) return false
    return true
  })

  if (sort === 'title') result.sort((a, b) => a.title.localeCompare(b.title, 'pt-BR'))
  if (sort === 'priority') result.sort((a, b) => priorityOrder[a.priority] - priorityOrder[b.priority])
  if (sort === 'due_date') result.sort((a, b) => (a.due_date ?? '9999').localeCompare(b.due_date ?? '9999'))
  if (sort === 'assignee') result.sort((a, b) => {
    if (!a.assignee) return b.assignee ? 1 : 0
    if (!b.assignee) return -1
    return a.assignee.name.localeCompare(b.assignee.name, 'pt-BR')
  })
  return result
}
