import type { Card, Sprint } from '@/types'

export type TableField = 'assignee' | 'status' | 'priority' | 'due_date' | 'flags'
export type BoardGroupBy = 'sprint' | 'assignee' | 'status' | 'priority'

/** Cards já filtrados e ordenados pela visualização do projeto. */
export interface TableLane {
  key: string
  sprint: Sprint | null
  cards: Card[]
  label?: string
  color?: string
}
