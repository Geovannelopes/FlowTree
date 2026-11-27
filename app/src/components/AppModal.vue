<script lang="ts">
// Compartilhado entre instâncias: só o modal superior recebe Escape e Tab.
const modalStack: symbol[] = []
let previousBodyOverflow = ''
</script>

<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import AppIcon from '@/components/AppIcon.vue'

withDefaults(defineProps<{
  title: string
  subtitle?: string
  size?: 'sm' | 'md' | 'lg' | 'xl'
  variant?: 'dialog' | 'drawer'
}>(), {
  subtitle: undefined,
  size: 'md',
  variant: 'dialog',
})
const emit = defineEmits<{ close: [] }>()

const SIZES = { sm: 'max-w-sm', md: 'max-w-lg', lg: 'max-w-2xl', xl: 'max-w-4xl' }
const panel = ref<HTMLElement | null>(null)
const layer = ref(50)
const instance = Symbol('modal')
let previousFocus: HTMLElement | null = null

function isTopmost(): boolean {
  return modalStack.at(-1) === instance && !document.querySelector('[role="alertdialog"]')
}

function focusableElements(): HTMLElement[] {
  return Array.from(panel.value?.querySelectorAll<HTMLElement>(
    'button:not(:disabled), a[href], input:not(:disabled), select:not(:disabled), textarea:not(:disabled), [tabindex="0"]',
  ) ?? []).filter((element) => element.tabIndex >= 0 && element.getClientRects().length > 0)
}

function close() {
  if (isTopmost()) emit('close')
}

function onKey(event: KeyboardEvent) {
  if (!isTopmost() || event.defaultPrevented) return
  if (event.key === 'Escape') {
    event.preventDefault()
    emit('close')
    return
  }
  if (event.key !== 'Tab') return
  const elements = focusableElements()
  const first = elements[0]
  const last = elements.at(-1)
  if (!first || !last) {
    event.preventDefault()
    panel.value?.focus()
    return
  }
  const active = document.activeElement
  if (event.shiftKey && (active === first || !panel.value?.contains(active))) {
    event.preventDefault()
    last.focus()
  } else if (!event.shiftKey && (active === last || !panel.value?.contains(active))) {
    event.preventDefault()
    first.focus()
  }
}

onMounted(async () => {
  previousFocus = document.activeElement instanceof HTMLElement ? document.activeElement : null
  if (!modalStack.length) {
    previousBodyOverflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'
  }
  modalStack.push(instance)
  layer.value = 50 + (modalStack.length - 1) * 10
  window.addEventListener('keydown', onKey)
  await nextTick()
  if (isTopmost()) {
    const autofocus = panel.value?.querySelector<HTMLElement>('[autofocus]')
    const target = autofocus ?? focusableElements()[0] ?? panel.value
    target?.focus()
  }
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', onKey)
  const wasTopmost = modalStack.at(-1) === instance
  const index = modalStack.indexOf(instance)
  if (index !== -1) modalStack.splice(index, 1)
  if (!modalStack.length) document.body.style.overflow = previousBodyOverflow
  if (wasTopmost && previousFocus?.isConnected) previousFocus.focus()
})
</script>

<template>
  <Teleport to="body">
    <div
      class="fixed inset-0 flex bg-black/30"
      :class="variant === 'drawer' ? 'items-stretch justify-end' : 'items-start justify-center overflow-y-auto p-4 sm:items-center'"
      :style="{ zIndex: layer }"
      @mousedown.self="close"
    >
      <div
        ref="panel"
        class="flex w-full flex-col bg-surface text-content shadow-xl"
        :class="variant === 'drawer' ? 'h-[100dvh] max-w-[680px] border-l border-border' : ['my-auto max-h-[calc(100dvh-2rem)] rounded-xl border border-border', SIZES[size]]"
        role="dialog"
        aria-modal="true"
        :aria-label="title"
        tabindex="-1"
      >
        <div class="flex items-start justify-between gap-4 border-b border-border px-5 py-4 sm:px-6">
          <div class="min-w-0">
            <h2 class="break-words text-lg font-bold text-content">{{ title }}</h2>
            <p v-if="subtitle" class="mt-1 text-sm text-muted">{{ subtitle }}</p>
          </div>
          <button type="button" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-muted hover:bg-surface-2 hover:text-content" aria-label="Fechar" @click="close">
            <AppIcon name="close" class="h-5 w-5" />
          </button>
        </div>
        <div class="min-h-0 flex-1 overflow-y-auto px-5 py-5 sm:px-6">
          <slot />
        </div>
        <div v-if="$slots.footer" class="flex flex-wrap items-center justify-end gap-2 border-t border-border px-5 py-4 sm:px-6">
          <slot name="footer" />
        </div>
      </div>
    </div>
  </Teleport>
</template>
