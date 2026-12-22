export const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December']
export const WEEKDAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday']

export const percent = (part, whole) => (whole ? Math.round((part / whole) * 100) : 0)

export const count = (n, word) => `${n} ${word}${n === 1 ? '' : 's'}`

// The name with the highest number, or null when they're all zero.
export function busiest(counts, names) {
  const most = Math.max(...counts)
  return most > 0 ? { name: names[counts.indexOf(most)], events: most } : null
}

// 4 → "4 min", 300 → "5 hours", 4000 → "3 days"
export function duration(minutes) {
  if (minutes === null) return 'None yet'
  if (minutes < 60) return `${Math.max(1, minutes)} min`
  if (minutes < 48 * 60) return count(Math.round(minutes / 60), 'hour')
  return count(Math.round(minutes / (24 * 60)), 'day')
}
