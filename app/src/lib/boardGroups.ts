import type { BoardColumn, PriorityOption } from '../types/index'
import type { BoardGroupBy, TableLane } from '../types/board'

/** Agrupa somente as tarefas recebidas, sem mudar suas sprints ou a ordem do Kanban. */
export function groupTableLanes(
  lanes: TableLane[], groupBy: BoardGroupBy, columns: BoardColumn[], priorities: PriorityOption[],
): TableLane[] {
  if (groupBy === 'sprint') return lanes
  const groups = new Map<string, TableLane>()
  for (const card of lanes.flatMap((lane) => lane.cards)) {
    const value = groupBy === 'assignee' ? card.assignee?.uuid ?? 'none'
      : groupBy === 'status' ? card.board_column_uuid : card.priority
    const key = `${groupBy}:${value}`
    let group = groups.get(key)
    if (!group) {
      const column = columns.find((item) => item.uuid === value)
      const priority = priorities.find((item) => item.slug === value)
      const label = groupBy === 'assignee' ? card.assignee?.name ?? 'Sem responsável'
        : groupBy === 'status' ? column?.name ?? 'Status indisponível'
          : priority?.name ?? ({ low: 'Baixa', medium: 'Média', high: 'Alta', urgent: 'Urgente' }[card.priority])
      const color = groupBy === 'status' ? column?.color : groupBy === 'priority' ? priority?.color : undefined
      group = { key, label, color, sprint: null, cards: [] }
      groups.set(key, group)
    }
    group.cards.push(card)
  }
  const ordered = [...groups.values()]
  if (groupBy === 'assignee') {
    return ordered.sort((a, b) => {
      if (a.key === 'assignee:none') return 1
      if (b.key === 'assignee:none') return -1
      return (a.label ?? '').localeCompare(b.label ?? '', 'pt-BR')
    })
  }
  const positions = new Map<string, number>(groupBy === 'status'
    ? columns.map((column) => [`status:${column.uuid}`, column.position])
    : priorities.map((priority) => [`priority:${priority.slug}`, priority.position]))
  return ordered.sort((a, b) => (positions.get(a.key) ?? Infinity) - (positions.get(b.key) ?? Infinity))
}
