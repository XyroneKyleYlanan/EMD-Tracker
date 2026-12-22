// Run with: npm test
import { test } from 'node:test'
import assert from 'node:assert/strict'
import { answerBlocks, historyFrom } from './assistant.js'

const card = { type: 'booking', name: 'Research Forum', event_date: '2027-01-20', end_date: null, event_time: '08:00', end_time: '17:00', location: 'University Hall' }

test('paragraphs, lists and bold', () => {
  assert.deepEqual(answerBlocks('Free on **Friday**:\n\n- University Hall\n\n- Gym\n\nWhich one?'), [
    { type: 'text', lines: [[{ text: 'Free on ' }, { text: 'Friday', bold: true }, { text: ':' }]] },
    { type: 'dots', lines: [[{ text: 'University Hall' }], [{ text: 'Gym' }]] },
    { type: 'text', lines: [[{ text: 'Which one?' }]] },
  ])
  assert.equal(answerBlocks('1. Open it\n2. Press Send')[0].type, 'numbers')
  assert.equal(answerBlocks('One line\nand the next')[0].lines.length, 2)
})

test('only addresses inside the app become links', () => {
  const link = (text) => answerBlocks(text)[0].lines[0][0]
  assert.deepEqual(link('[Book a venue](/department/book)'), { text: 'Book a venue', to: '/department/book' })
  for (const outside of ['https://evil.example', '//evil.example', 'javascript:alert(1)', '/\\evil.example']) {
    assert.deepEqual(link(`[Click](${outside})`).to, undefined, outside)
  }
})

test('HTML stays plain text', () => {
  assert.deepEqual(answerBlocks('<img src=x onerror=alert(1)>')[0].lines[0], [{ text: '<img src=x onerror=alert(1)>' }])
})

test('the card is described to the server, before and after it was sent', () => {
  const chat = [{ from: 'person', text: 'Book it' }, { from: 'assistant', text: 'Check the card.', card }]
  assert.equal(historyFrom(chat)[2].text, '(On my screen: a card with Research Forum, Wed, Jan 20, 2027 · 8:00 AM – 5:00 PM · University Hall. Not sent yet.)')
  chat[1].done = 'Sent.'
  assert.match(historyFrom(chat)[2].text, /University Hall\. Sent\.\)$/)
})

test('only the last messages are sent', () => {
  const long = Array.from({ length: 20 }, (_, i) => ({ from: 'person', text: `${i}` }))
  assert.equal(historyFrom(long).length, 12)
  assert.equal(historyFrom(long).at(-1).text, '19')
})
