// What each Schedule column can be filtered by. `values` says which choices a
// row belongs to; an empty string is the "nothing there" choice.

const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December']

const TIMES = {
  morning: 'Morning, before 12 PM',
  afternoon: 'Afternoon, 12 to 5 PM',
  evening: 'Evening, from 5 PM',
  '': 'No time yet',
}

// The same names as the badges in the Event column.
const STATUSES = {
  pencil: 'Pencil booked',
  upcoming: 'Upcoming',
  ongoing: 'Ongoing',
  completed: 'Completed',
  cancelled: 'Cancelled',
  rescheduled: 'Rescheduled',
  overlap: 'Overlap',
  green: 'On Track',
  yellow: 'At Risk',
  red: 'Critical',
}

const monthNumber = (date) => Number(date.slice(5, 7))

// An event is in every month it runs in (October 30 to November 2 is in both).
function monthsOf({ event_date, end_date }) {
  const first = monthNumber(event_date)
  const last = !end_date ? first : end_date.slice(0, 4) > event_date.slice(0, 4) ? 12 : monthNumber(end_date)
  return Array.from({ length: last - first + 1 }, (_, i) => String(first + i))
}

function timeOf({ event_time }) {
  if (!event_time) return ''
  const hour = Number(event_time.slice(0, 2))
  return hour < 12 ? 'morning' : hour < 17 ? 'afternoon' : 'evening'
}

function statusesOf(row) {
  const active = row.status === 'upcoming'
  return [
    row.ongoing ? 'ongoing' : row.status,
    row.original_date && 'rescheduled',
    row.clashes?.length > 0 && 'overlap',
    active && row.needs_preparation && row.readiness,
  ].filter(Boolean)
}

export const COLUMNS = [
  { key: 'date', label: 'Date', values: monthsOf, names: Object.fromEntries(MONTHS.map((name, i) => [i + 1, name])), order: MONTHS.map((_, i) => String(i + 1)) },
  { key: 'time', label: 'Time', values: (row) => [timeOf(row)], names: TIMES, order: Object.keys(TIMES) },
  { key: 'event', label: 'Event', values: statusesOf, names: STATUSES, order: Object.keys(STATUSES) },
  { key: 'type', label: 'Type', values: (row) => [row.event_type], names: { internal: 'Internal', external: 'External' }, order: ['internal', 'external'] },
  { key: 'department', label: 'Department', values: (row) => [row.department || ''], names: { '': 'No department' } },
  { key: 'venue', label: 'Venue', values: (row) => [row.venue || ''], names: { '': 'Other / not listed' } },
  { key: 'control', label: 'Control #', values: (row) => [row.control_number ? 'yes' : ''], names: { yes: 'Has a number', '': 'No number' }, order: ['yes', ''] },
  { key: 'remarks', label: 'Remarks', values: (row) => [row.remarks ? 'yes' : ''], names: { yes: 'Has remarks', '': 'No remarks' }, order: ['yes', ''] },
]

/**
 * A column's choices: only what the year has, plus whatever is ticked (so a
 * choice kept from another year can still be unticked).
 */
export function choicesFor({ values, names, order }, rows, selected = []) {
  const found = [...new Set([...rows.flatMap(values), ...selected])]
  const name = (value) => names[value] ?? value
  const rank = (value) => (order ? order.indexOf(value) : value === '' ? 1 : 0)
  return found
    .sort((a, b) => rank(a) - rank(b) || (order ? 0 : name(a).localeCompare(name(b), 'en', { numeric: true })))
    .map((value) => ({ value, label: name(value) }))
}

// A row stays when every filtered column has at least one of its ticked choices.
export function matchesFilters(row, filters) {
  return COLUMNS.every(({ key, values }) => !filters[key]?.length || values(row).some((value) => filters[key].includes(value)))
}

// The month heading a row goes under: where it starts, or the first ticked month it runs in.
export function monthFor(row, filters) {
  return monthsOf(row).find((month) => filters.date?.includes(month)) ?? String(monthNumber(row.event_date))
}
