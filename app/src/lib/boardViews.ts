import type { BoardFilters, BoardSort } from './board'
import type { BoardGroupBy, TableField } from '../types/board'

/** Preferências privadas de uma visualização, persistidas por usuário/projeto. */
export interface BoardViewSettings {
  view: 'table' | 'kanban'
  filters: BoardFilters
  sort: BoardSort
  scope: string
  groupBy: BoardGroupBy
  visibleFields: TableField[]
}

export interface SavedBoardView {
  uuid: string
  name: string
  settings: BoardViewSettings
}

/** Alterar o quadro após aplicar uma visualização não altera sua cópia salva. */
export function copyBoardViewSettings(settings: BoardViewSettings): BoardViewSettings {
  return { ...settings, filters: { ...settings.filters }, visibleFields: [...settings.visibleFields] }
}
