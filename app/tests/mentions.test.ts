import assert from 'node:assert/strict'
import { test } from 'node:test'
import { commentSegments, decodeMentions, editMentionDraft, encodeMentions, insertMention, mentionQuery } from '../src/lib/mentions.ts'

const ana = { uuid: '11111111-1111-4111-8111-111111111111', name: 'Ana Souza' }
const otherAna = { uuid: '22222222-2222-4222-8222-222222222222', name: 'Ana Souza' }
const token = (person = ana) => `@[${person.name}](${person.uuid})`

test('decodifica e recodifica menções sem alterar texto, URLs ou quebras de linha', () => {
  const body = `Olá ${token()}!\nhttps://example.com?q=a&b=c <script>alert(1)</script>`
  const draft = decodeMentions(body)
  assert.equal(draft.text, 'Olá @Ana Souza!\nhttps://example.com?q=a&b=c <script>alert(1)</script>')
  assert.equal(encodeMentions(draft), body)
  assert.equal(commentSegments(body)[1]?.uuid, ana.uuid)
  assert.ok(commentSegments(body).at(-1)?.text.includes('<script>'))
})

test('nomes iguais mantêm a identidade de cada referência por intervalo', () => {
  const body = `${token()} e ${token(otherAna)}`
  let draft = decodeMentions(body)
  draft = editMentionDraft(draft, 'Olá ' + draft.text)
  assert.equal(encodeMentions(draft), `Olá ${body}`)
  const second = draft.references[1]!
  draft = editMentionDraft(draft, draft.text.slice(0, second.start) + draft.text.slice(second.end))
  assert.equal(draft.references.length, 1)
  assert.equal(draft.references[0]?.uuid, ana.uuid)
  assert.ok(!encodeMentions(draft).includes(otherAna.uuid))
})

test('editar um nome desassocia a referência e não notifica uma pessoa antiga', () => {
  const draft = decodeMentions(`Olá ${token()}!`)
  const edited = editMentionDraft(draft, draft.text.replace('Ana', 'Bia'))
  assert.equal(edited.references.length, 0)
  assert.equal(encodeMentions(edited), 'Olá @Bia Souza!')
  const suffix = editMentionDraft(decodeMentions(token()), '@Ana SouzaX')
  assert.equal(suffix.references.length, 0)
})

test('inserir menção substitui apenas a busca atual, preservando o texto posterior', () => {
  const draft = { text: 'Olá @An, pode revisar?', references: [] }
  const selected = insertMention(draft, 4, 7, ana)
  assert.equal(selected.text, 'Olá @Ana Souza , pode revisar?')
  assert.equal(encodeMentions(selected), `Olá ${token()} , pode revisar?`)
  assert.equal(selected.references[0]?.uuid, ana.uuid)
})

test('texto comum e tokens inválidos não são convertidos em menções', () => {
  const body = 'nome@example.com @Ana @[Ana](invalido) <img src=x>'
  assert.deepEqual(decodeMentions(body), { text: body, references: [] })
  assert.deepEqual(commentSegments(body), [{ text: body }])
  assert.equal(mentionQuery('nome@example.com', 16), null)
  assert.deepEqual(mentionQuery('Olá @Ana', 8), { start: 4, query: 'Ana' })
})

test('substituir todo o comentário remove as referências anteriores', () => {
  const draft = decodeMentions(`${token()} confira ${token(otherAna)}`)
  const cleared = editMentionDraft(draft, 'Novo comentário sem menções')
  assert.deepEqual(cleared.references, [])
  assert.equal(encodeMentions(cleared), cleared.text)
})

test('apagar a primeira de duas menções com nomes iguais preserva a pessoa restante', () => {
  const draft = decodeMentions(`${token()} ${token(otherAna)}`)
  const second = draft.references[1]!
  const text = draft.text.slice(second.start)
  for (const inputType of ['deleteByCut', 'deleteContentBackward', 'deleteContentForward']) {
    const changed = editMentionDraft(draft, text, { start: 0, end: second.start, inputType })
    assert.equal(encodeMentions(changed), token(otherAna))
  }
})

test('inserir texto repetido antes de uma menção não transfere sua identidade para a cópia', () => {
  const draft = decodeMentions(token())
  const changed = editMentionDraft(draft, `@Ana Souza ${draft.text}`, { start: 0, end: 0, inputType: 'insertFromPaste' })
  assert.equal(encodeMentions(changed), `@Ana Souza ${token()}`)
  assert.equal(changed.references[0]?.start, 11)
})

test('colar sobre uma seleção desassocia somente as menções substituídas', () => {
  const draft = decodeMentions(`${token()} e ${token(otherAna)}`)
  const first = draft.references[0]!
  const changed = editMentionDraft(draft, `Bia${draft.text.slice(first.end)}`, { start: first.start, end: first.end, inputType: 'insertFromPaste' })
  assert.equal(encodeMentions(changed), `Bia e ${token(otherAna)}`)
})

test('sem intervalo confiável, uma remoção ambígua não menciona a pessoa errada', () => {
  const draft = decodeMentions(`${token()} ${token(otherAna)}`)
  const changed = editMentionDraft(draft, '@Ana Souza')
  assert.deepEqual(changed.references, [])
  assert.equal(encodeMentions(changed), '@Ana Souza')
})

test('backspace com cursor identifica o intervalo removido e preserva menções posteriores', () => {
  const draft = decodeMentions(`x${token()} e ${token(otherAna)}`)
  const changed = editMentionDraft(draft, draft.text.slice(1), { start: 1, end: 1, inputType: 'deleteContentBackward' })
  assert.equal(encodeMentions(changed), `${token()} e ${token(otherAna)}`)
})

test('colar o mesmo nome sobre a seleção não reaproveita uma identidade escondida', () => {
  const draft = decodeMentions(token())
  const changed = editMentionDraft(draft, draft.text, { start: 0, end: draft.text.length, inputType: 'insertFromPaste' })
  assert.deepEqual(changed.references, [])
  assert.equal(encodeMentions(changed), '@Ana Souza')
})
