<script setup lang="ts">
import { computed, ref } from 'vue'
import type { BoardColumn, Priority } from '@/types'
import { useMetaStore } from '@/stores/meta'
import AppModal from '@/components/AppModal.vue'
import AppSelect from '@/components/AppSelect.vue'

export interface BulkCardChanges {
  assignee_uuid?: string | null
  board_column_uuid?: string
  priority?: Priority
}
const props = defineProps<{ count: number; columns: BoardColumn[]; busy: boolean; error: string }>()
const emit = defineEmits<{ close: []; apply: [changes: BulkCardChanges] }>()
const meta = useMetaStore()
const assignee = ref('__keep')
const status = ref('__keep')
const priority = ref('__keep')
const changes = computed<BulkCardChanges>(() => ({
  ...(assignee.value !== '__keep' ? { assignee_uuid: assignee.value || null } : {}),
  ...(status.value !== '__keep' ? { board_column_uuid: status.value } : {}),
  ...(priority.value !== '__keep' ? { priority: priority.value as Priority } : {}),
}))
const keep = { value: '__keep', label: 'Manter valor atual' }
</script>

<template>
  <AppModal :title="`Editar ${count} ${count === 1 ? 'tarefa' : 'tarefas'}`" @close="!busy && emit('close')">
    <form id="bulk-edit-form" class="space-y-4" @submit.prevent="!busy && Object.keys(changes).length && emit('apply', changes)">
      <p class="text-sm text-muted">Escolha os campos que deseja alterar em todas as tarefas selecionadas. Os demais valores serão mantidos.</p>
      <label class="block"><span class="label">Responsável</span><AppSelect v-model="assignee" aria-label="Responsável em lote" :disabled="busy" :options="[keep, {value: '', label: 'Sem responsável'}, ...meta.assignees.map(u => ({value: u.uuid, label: u.name}))]" /></label>
      <label class="block"><span class="label">Status</span><AppSelect v-model="status" aria-label="Status em lote" :disabled="busy" :options="[keep, ...props.columns.map(c => ({value: c.uuid, label: c.name}))]" /></label>
      <label class="block"><span class="label">Prioridade</span><AppSelect v-model="priority" aria-label="Prioridade em lote" :disabled="busy" :options="[keep, ...meta.priorities.map(p => ({value: p.slug, label: p.name}))]" /></label>
      <p class="text-sm text-muted">Se alguma tarefa não puder receber a alteração, o lote inteiro será mantido como está.</p>
      <p v-if="error" class="rounded-lg bg-red-100 p-3 text-sm text-red-800 dark:bg-red-900/40 dark:text-red-200" role="alert">{{ error }}</p>
    </form>
    <template #footer>
      <button class="btn-secondary" :disabled="busy" @click="emit('close')">Cancelar</button>
      <button class="btn-primary" type="submit" form="bulk-edit-form" :disabled="busy || !Object.keys(changes).length">{{ busy ? 'Aplicando…' : 'Aplicar alterações' }}</button>
    </template>
  </AppModal>
</template>
