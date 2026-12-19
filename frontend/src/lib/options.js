// Dropdown choices that open a small "add a new one" box instead of picking something.
export const NEW_VENUE = '__new_venue'
export const NEW_DEPARTMENT = '__new_department'

// Venues grouped under their building, like the colors in the schedule.
export function venueChoices(venues, buildings) {
  return [...buildings, { id: null, name: 'Other venues' }].flatMap((b) =>
    venues.filter((v) => (v.building_id ?? null) === b.id).map((v) => ({ value: String(v.id), label: v.name, group: b.name })))
}

// The usual answers, so nobody types the same one again and again.
export const DECLINE_REASONS = [
  'The venue is needed for another event',
  'The venue is under repair',
  'The venue doesn\'t fit this event',
  'It\'s too close to the date',
  'Some details are missing. Please book again',
]
export const BACK_OUT_REASONS = [
  'The event is postponed',
  'The event won\'t push through',
  'The speaker or guest is unavailable',
  'We moved to another venue',
]
