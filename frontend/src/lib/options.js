// Dropdown choices that open a small "add a new one" box instead of picking something.
export const NEW_VENUE = '__new_venue'
export const NEW_DEPARTMENT = '__new_department'

// Venues grouped under their building, like the colors in the schedule.
export function venueChoices(venues, buildings) {
  return [...buildings, { id: null, name: 'Other venues' }].flatMap((b) =>
    venues.filter((v) => (v.building_id ?? null) === b.id).map((v) => ({ value: String(v.id), label: v.name, group: b.name })))
}
