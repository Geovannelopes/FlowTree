<script setup lang="ts">
import { computed, nextTick, ref, useId, watch } from 'vue'
import { decodeMentions, editMentionDraft, encodeMentions, insertMention, mentionQuery, type MentionEdit } from '@/lib/mentions'
import type { MentionUser } from '@/types'
import UserAvatar from '@/components/UserAvatar.vue'

const props = withDefaults(defineProps<{
  modelValue: string
  users: MentionUser[]
  label: string
  disabled?: boolean
  loading?: boolean
}>(), { disabled: false, loading: false })
const emit = defineEmits<{ 'update:modelValue': [value: string]; submit: [] }>()
const input = ref<HTMLTextAreaElement | null>(null)
const draft = ref(decodeMentions(props.modelValue))
const caret = ref(0)
const focused = ref(false)
const dismissed = ref(false)
const active = ref(0)
const listId = useId()
let pendingEdit: { text: string; edit: MentionEdit } | null = null
const query = computed(() => {
  if (!focused.value || dismissed.value || props.disabled) return null
  if (draft.value.references.some((r) => caret.value >= r.start && caret.value <= r.end)) return null
  const result = mentionQuery(draft.value.text, caret.value)
  return result && !draft.value.references.some((reference) => reference.start === result.start) ? result : null
})
const candidates = computed(() => {
  if (!query.value) return []
  const search = query.value.query.trim().normalize('NFD').replace(/\p{Diacritic}/gu, '').toLocaleLowerCase('pt-BR')
  return props.users.filter((user) => user.name.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLocaleLowerCase('pt-BR').includes(search)).slice(0, 8)
})
const mentioned = computed(() => [...new Map(draft.value.references.map((r) => [r.uuid, r])).values()])
watch(() => props.modelValue, (value) => {
  if (value !== encodeMentions(draft.value)) {
    pendingEdit = null
    draft.value = decodeMentions(value)
    dismissed.value = true
  }
})
watch(candidates, () => { active.value = 0 })

function beforeInput(event: Event) {
  const element = event.target as HTMLTextAreaElement
  pendingEdit = {
    text: draft.value.text,
    edit: { start: element.selectionStart, end: element.selectionEnd, inputType: (event as InputEvent).inputType },
  }
}

function onInput(event: Event) {
  const element = event.target as HTMLTextAreaElement
  const edit = pendingEdit?.text === draft.value.text ? pendingEdit.edit : undefined
  pendingEdit = null
  draft.value = editMentionDraft(draft.value, element.value, edit)
  caret.value = element.selectionStart
  dismissed.value = false
  emit('update:modelValue', encodeMentions(draft.value))
}

function updateCaret() {
  caret.value = input.value?.selectionStart ?? 0
}

async function choose(user: MentionUser) {
  if (!query.value) return
  pendingEdit = null
  const start = query.value.start
  draft.value = insertMention(draft.value, start, caret.value, user)
  const reference = draft.value.references.find((r) => r.start === start && r.uuid === user.uuid)!
  caret.value = reference.end + 1
  dismissed.value = true
  emit('update:modelValue', encodeMentions(draft.value))
  await nextTick()
  input.value?.focus()
  input.value?.setSelectionRange(caret.value, caret.value)
}

function keydown(event: KeyboardEvent) {
  if (query.value) {
    if (event.key === 'Escape') {
      event.preventDefault()
      event.stopPropagation()
      dismissed.value = true
      return
    }
    if (candidates.value.length && ['ArrowDown', 'ArrowUp', 'Enter'].includes(event.key) && !event.ctrlKey && !event.metaKey) {
      event.preventDefault()
      if (event.key === 'Enter') void choose(candidates.value[active.value]!)
      else active.value = (active.value + (event.key === 'ArrowDown' ? 1 : -1) + candidates.value.length) % candidates.value.length
      return
    }
  }
  if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
    event.preventDefault()
    emit('submit')
  }
}
</script>

<template>
  <div class="min-w-0">
    <textarea ref="input" :value="draft.text" :aria-label="label" :disabled="disabled" class="input min-h-[88px]" rows="3" placeholder="Escreva um comentário… Use @ para mencionar alguém." :aria-expanded="!!query" :aria-controls="query ? listId : undefined" :aria-activedescendant="query && candidates.length ? `${listId}-${active}` : undefined" aria-autocomplete="list" @beforeinput="beforeInput" @input="onInput" @keydown="keydown" @keyup="updateCaret" @click="updateCaret" @focus="focused = true; updateCaret()" @blur="focused = false" />
    <div v-if="query" class="mt-1 overflow-hidden rounded-lg border border-border bg-surface shadow-sm">
      <p class="border-b border-border px-3 py-2 text-xs text-muted">Mencionar uma pessoa</p>
      <ul :id="listId" role="listbox" aria-label="Pessoas para mencionar" class="max-h-48 overflow-y-auto">
        <li v-for="(user, index) in candidates" :id="`${listId}-${index}`" :key="user.uuid" role="option" :aria-selected="index === active" class="flex min-h-10 cursor-pointer items-center gap-2 px-3 py-2 text-sm" :class="index === active ? 'bg-surface-2 text-content' : 'text-muted'" @mousedown.prevent="choose(user)">
          <UserAvatar :name="user.name" :src="user.avatar_url" :size="24" />
          <span class="truncate">{{ user.name }}</span>
          <span v-if="users.filter(u => u.name === user.name).length > 1" class="ml-auto text-xs text-subtle">{{ user.uuid.slice(0, 8) }}</span>
        </li>
        <li v-if="!candidates.length" class="px-3 py-3 text-sm text-muted">{{ loading ? 'Carregando pessoas…' : 'Nenhuma pessoa encontrada.' }}</li>
      </ul>
    </div>
    <p v-if="mentioned.length" class="mt-1.5 text-xs text-muted">Menções: <span v-for="(person, index) in mentioned" :key="person.uuid" class="font-medium text-content">{{ index ? ', ' : '' }}{{ person.name }}</span></p>
  </div>
</template>
