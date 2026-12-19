// Calendar days as "2027-01-20" and months as "2027-01", always in local time.
export const toIso = (date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`

export function parseDate(iso) {
  const [y, m, d] = iso.split('-').map(Number)
  return new Date(y, m - 1, d || 1)
}

export const today = () => toIso(new Date())

export function addDays(iso, count) {
  const date = parseDate(iso)
  date.setDate(date.getDate() + count)
  return toIso(date)
}

export function addMonths(month, count) {
  const date = parseDate(month)
  date.setMonth(date.getMonth() + count)
  return toIso(date).slice(0, 7)
}

// The weeks a month's page shows, Sunday first. Days of other months are null.
export function weeksOf(month) {
  const first = parseDate(month)
  const days = new Date(first.getFullYear(), first.getMonth() + 1, 0).getDate()
  const cells = [
    ...Array(first.getDay()).fill(null),
    ...Array.from({ length: days }, (_, i) => `${month}-${String(i + 1).padStart(2, '0')}`),
  ]
  while (cells.length % 7) cells.push(null)
  return Array.from({ length: cells.length / 7 }, (_, i) => cells.slice(i * 7, i * 7 + 7))
}
