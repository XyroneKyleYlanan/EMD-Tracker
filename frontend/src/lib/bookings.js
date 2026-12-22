import { parseDate } from './dates.js'
import { formatDateRange, formatDateShort, formatTimeRange } from './format.js'

// ["Wed, Jan 20, 2027", "8:00 AM – 5:00 PM · University Hall"]
export function slotLines(slot) {
  return [
    formatDateRange(slot.event_date, slot.end_date, formatDateShort),
    `${formatTimeRange(slot.event_time, slot.end_time) || 'Time TBA'} · ${slot.location || 'Venue TBA'}`,
  ]
}

export const slotText = (slot) => slotLines(slot).join(' · ')

export const deleteEventQuestion = (event) => ({
  title: 'Delete this event?',
  details: [event.name, ...slotLines(event)],
  message: 'Its tasks and files are deleted too. This can\'t be undone.',
  action: 'Delete',
})

// In the order they were sent. Online, a later booking can have a smaller id.
export const oldestFirst = (a, b) => a.created_at.localeCompare(b.created_at) || a.id - b.id

// 1st, 2nd, 3rd, 4th, 11th, 21st
export function ordinal(n) {
  const tail = n % 100 > 10 && n % 100 < 14 ? 'th' : { 1: 'st', 2: 'nd', 3: 'rd' }[n % 10] || 'th'
  return `${n}${tail}`
}

// "1st in line, behind Pencil booked by CAS"
export function placeText({ place, behind }) {
  const holders = behind.map((b) => b.name).join(', ')
  return `${ordinal(place)} in line${holders ? ` · Taken now: ${holders}` : ''}`
}

export function hasStarted(slot) {
  const start = parseDate(slot.event_date)
  const [hours, minutes] = (slot.event_time || '00:00').split(':').map(Number)
  start.setHours(hours, minutes)
  return start <= new Date()
}
