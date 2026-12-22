import { slotText } from './bookings.js'

// Shown before the first question, so people see what it can do.
export const EXAMPLES = {
  admin: ['What events are on this week?', 'Which venues are free this Friday?', 'Which bookings are waiting for approval?', 'Add an event for me'],
  officer: ['What events are on this week?', 'Which bookings are waiting for approval?', 'Which events are At Risk or Critical?', 'How do I decline a booking?'],
  staff: ['What are my tasks?', 'What events are on this week?', 'Which venues are free this Friday?', 'How do I update my task?'],
  department: ['Which days are free this month?', 'Book a venue for me', 'What\'s the status of my bookings?', 'Is there an event this Friday?'],
}

// The server takes the last few messages only.
const KEPT = 12

/**
 * The chat so far, as the server wants it. A card isn't part of the text, so
 * it's described, or "make it 3 PM" would have nothing to change.
 */
export function historyFrom(messages) {
  return messages.flatMap(({ from, text, card, done }) => [
    { from, text: text.slice(0, 4000) },
    ...(card ? [{ from: 'person', text: `(On my screen: a card with ${card.name}, ${slotText(card)}. ${done || 'Not sent yet.'})` }] : []),
  ]).slice(-KEPT)
}

// [{ text, bold, to }]: only addresses inside the app become links.
function inline(text) {
  return text.split(/(\*\*[^*]+\*\*|\[[^\]]+\]\([^)\s]+\))/).filter(Boolean).map((part) => {
    const link = part.match(/^\[([^\]]+)\]\(([^)]+)\)$/)
    if (link) return /^\/[a-z]/.test(link[2]) ? { text: link[1], to: link[2] } : { text: link[1] }
    return part.startsWith('**') && part.endsWith('**') && part.length > 4 ? { text: part.slice(2, -2), bold: true } : { text: part }
  })
}

/**
 * An answer as blocks to draw: paragraphs, and lists with dots or numbers.
 * Drawn as text, never as HTML, so an event's name can't add anything to the page.
 */
export function answerBlocks(text) {
  const blocks = []
  let broken = true
  for (const raw of text.split('\n')) {
    const line = raw.trim()
    if (!line) {
      broken = true
      continue
    }
    const item = line.match(/^(?:([-*•])|\d+[.)])\s+(.+)$/)
    const type = !item ? 'text' : item[1] ? 'dots' : 'numbers'
    const last = blocks.at(-1)
    // A list goes on after an empty line; a paragraph doesn't.
    if (last?.type === type && (!broken || type !== 'text')) last.lines.push(inline(item ? item[2] : line))
    else blocks.push({ type, lines: [inline(item ? item[2] : line.replace(/^#+\s+/, ''))] })
    broken = false
  }
  return blocks
}
