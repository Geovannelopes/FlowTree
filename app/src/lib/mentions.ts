export interface MentionReference {
  uuid: string
  name: string
  start: number
  end: number
}

export interface MentionDraft {
  text: string
  references: MentionReference[]
}

export interface MentionEdit {
  start: number
  end: number
  inputType: string
}

export type CommentSegment = { text: string; uuid?: string }

const tokenPattern = /@\[([^\]\r\n]+)\]\(([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})\)/gi

/** Stored tokens become plain labels in the editor, keeping identity outside the text. */
export function decodeMentions(body: string): MentionDraft {
  let text = ''
  let cursor = 0
  const references: MentionReference[] = []
  for (const match of body.matchAll(tokenPattern)) {
    text += body.slice(cursor, match.index)
    const start = text.length
    text += `@${match[1]}`
    references.push({ uuid: match[2]!, name: match[1]!, start, end: text.length })
    cursor = match.index + match[0].length
  }
  return { text: text + body.slice(cursor), references }
}

export function encodeMentions(draft: MentionDraft): string {
  let body = ''
  let cursor = 0
  for (const reference of [...draft.references].sort((a, b) => a.start - b.start)) {
    if (reference.start < cursor || draft.text.slice(reference.start, reference.end) !== `@${reference.name}`) continue
    body += draft.text.slice(cursor, reference.start)
    body += `@[${reference.name}](${reference.uuid})`
    cursor = reference.end
  }
  return body + draft.text.slice(cursor)
}

/** beforeinput identifies which occurrence was edited, even when labels repeat. */
function editRange(before: string, after: string, edit?: MentionEdit): { start: number; end: number } {
  if (edit && /^(insert|delete)/.test(edit.inputType)) {
    let { start, end } = edit
    const removed = before.length - after.length
    if (start === end && removed > 0 && edit.inputType.startsWith('delete')) {
      if (edit.inputType.endsWith('Backward')) start -= removed
      else if (edit.inputType.endsWith('Forward')) end += removed
    }
    const inserted = after.length - before.length + end - start
    if (start >= 0 && end >= start && end <= before.length && inserted >= 0
      && before.slice(0, start) === after.slice(0, start)
      && before.slice(end) === after.slice(start + inserted)) return { start, end }
  }

  // Undo, composition and older browsers may not provide a usable range. If
  // repeated text makes the edit ambiguous, invalidate the whole ambiguous
  // interval instead of attaching the remaining label to the wrong person.
  let prefix = 0
  while (prefix < before.length && prefix < after.length && before[prefix] === after[prefix]) prefix++
  let suffix = 0
  while (suffix < before.length && suffix < after.length
    && before[before.length - suffix - 1] === after[after.length - suffix - 1]) suffix++
  const shorter = Math.min(before.length, after.length)
  return prefix + suffix > shorter
    ? { start: shorter - suffix, end: before.length - (shorter - prefix) }
    : { start: prefix, end: before.length - suffix }
}

/** An edit through a mention removes its identity; it must be selected again. */
export function editMentionDraft(draft: MentionDraft, text: string, edit?: MentionEdit): MentionDraft {
  if (draft.text === text && (!edit || edit.start === edit.end)) return { text, references: [...draft.references] }
  const { start, end: oldEnd } = editRange(draft.text, text, edit)
  const difference = text.length - draft.text.length
  const references = draft.references.flatMap((reference) => {
    if (reference.end <= start) {
      // Appending letters to @Ana changes the label, rather than mentioning Ana in @Anabela.
      if (reference.end === start && /[\p{L}\p{N}_]/u.test(text[start] ?? '')) return []
      return [reference]
    }
    if (reference.start >= oldEnd) {
      const moved = { ...reference, start: reference.start + difference, end: reference.end + difference }
      if (/[\p{L}\p{N}_@]/u.test(text[moved.start - 1] ?? '')) return []
      return [moved]
    }
    return []
  })
  return { text, references }
}

export function insertMention(draft: MentionDraft, start: number, end: number, user: { uuid: string; name: string }): MentionDraft {
  const name = user.name.replace(/[\]\r\n]/g, ' ').trim()
  const label = `@${name}`
  const text = draft.text.slice(0, start) + label + ' ' + draft.text.slice(end)
  const changed = editMentionDraft(draft, text, { start, end, inputType: 'insertReplacementText' })
  changed.references.push({ uuid: user.uuid, name, start, end: start + label.length })
  changed.references.sort((a, b) => a.start - b.start)
  return changed
}

export function commentSegments(body: string): CommentSegment[] {
  const draft = decodeMentions(body)
  const segments: CommentSegment[] = []
  let cursor = 0
  for (const reference of draft.references) {
    if (cursor < reference.start) segments.push({ text: draft.text.slice(cursor, reference.start) })
    segments.push({ text: draft.text.slice(reference.start, reference.end), uuid: reference.uuid })
    cursor = reference.end
  }
  if (cursor < draft.text.length) segments.push({ text: draft.text.slice(cursor) })
  return segments
}

export function mentionQuery(text: string, caret: number): { start: number; query: string } | null {
  const before = text.slice(0, caret)
  const match = /(?:^|\s)@([^@\n\r]{0,60})$/.exec(before)
  return match ? { start: caret - match[1]!.length - 1, query: match[1]! } : null
}
