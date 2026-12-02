<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'

const props = defineProps<{ total?: number; completed?: number }>()
const done = computed(() => Math.min(props.total ?? 0, Math.max(0, props.completed ?? 0)))
</script>

<template>
  <span v-if="total" class="inline-flex items-center gap-1.5 text-xs text-muted" :aria-label="`Checklist: ${done} de ${total} etapas concluídas`" :title="`Checklist: ${done} de ${total} etapas concluídas`">
    <AppIcon name="check" class="h-3.5 w-3.5" />
    <span>{{ done }}/{{ total }}</span>
    <span class="h-1 w-12 overflow-hidden rounded-full bg-border" aria-hidden="true">
      <span class="block h-full rounded-full bg-brand-500" :style="{ width: `${done / total * 100}%` }" />
    </span>
  </span>
</template>
