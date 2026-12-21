import { addDays, parseDate } from './dates.js'

const day = (iso) => iso.replaceAll('-', '')
const time = (hhmm) => `${hhmm.slice(0, 2)}${hhmm.slice(3, 5)}00`

/**
 * A link that opens Google Calendar with the event filled in; the person only
 * clicks Save. Several days with times repeat those hours each day, and an
 * event with no time yet is all day.
 */
export function googleCalendarUrl(event) {
  const first = event.event_date
  const last = event.end_date || first
  const params = {
    action: 'TEMPLATE',
    text: event.name,
    ctz: 'Asia/Manila',
    location: [event.location, 'New Era University'].filter(Boolean).join(', '),
    details: [
      event.department && `Department: ${event.department}`,
      event.event_time && !event.end_time && 'End time to be announced.',
      globalThis.location && `From EMD Tracker: ${globalThis.location.origin}`,
    ].filter(Boolean).join('\n'),
  }

  if (!event.event_time) {
    // Google's end day is the day after the last one.
    params.dates = `${day(first)}/${day(addDays(last, 1))}`
  } else {
    const start = event.event_time.slice(0, 5)
    const [hours, minutes] = start.split(':').map(Number)
    const end = event.end_time?.slice(0, 5) || `${String((hours + 1) % 24).padStart(2, '0')}:${String(minutes).padStart(2, '0')}`
    // Hours that run past midnight end the next day.
    params.dates = `${day(first)}T${time(start)}/${day(end > start ? first : addDays(first, 1))}T${time(end)}`
    const days = Math.round((parseDate(last) - parseDate(first)) / 86400000) + 1
    if (days > 1) params.recur = `RRULE:FREQ=DAILY;COUNT=${days}`
  }

  return `https://calendar.google.com/calendar/render?${new URLSearchParams(params)}`
}
