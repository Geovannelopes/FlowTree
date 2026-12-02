<script setup lang="ts">
import { computed } from 'vue'
import { commentSegments } from '@/lib/mentions'
const props = defineProps<{ body: string }>()
const segments = computed(() => commentSegments(props.body))
</script>

<template>
  <p class="whitespace-pre-wrap break-words text-sm text-content"><template v-for="(segment, index) in segments" :key="index"><span v-if="segment.uuid" class="rounded bg-brand-100 px-0.5 font-semibold text-brand-700 dark:bg-brand-900/40 dark:text-brand-100">{{ segment.text }}</span><template v-else>{{ segment.text }}</template></template></p>
</template>
