// Solid readiness colors, for the edge of a calendar event and the donut chart.
export const READINESS_HEX = {
  green: '#059669',
  yellow: '#d97706',
  red: '#dc2626',
  completed: '#64748b',
  scheduled: '#0891b2',
  cancelled: '#9ca3af',
}

// The name and color of every status, the same wherever it's shown.
export const BADGES = {
  green: { label: 'On Track', classes: 'bg-emerald-100 text-emerald-800 border-emerald-200' },
  yellow: { label: 'At Risk', classes: 'bg-amber-100 text-amber-800 border-amber-200' },
  red: { label: 'Critical', classes: 'bg-rose-100 text-rose-800 border-rose-200' },
  ongoing: { label: 'Ongoing', classes: 'bg-blue-100 text-blue-800 border-blue-200' },
  completed: { label: 'Completed', classes: 'bg-slate-100 text-slate-700 border-slate-200' },
  scheduled: { label: 'Scheduled', classes: 'bg-cyan-50 text-cyan-800 border-cyan-200' },
  cancelled: { label: 'Cancelled', classes: 'bg-gray-100 text-gray-500 border-gray-200' },
  // Where a department's booking stands. Dashed means it's only penciled in.
  pencil: { label: 'Pencil booked', classes: 'bg-white text-gray-700 border-dashed border-gray-500' },
  waitlisted: { label: 'Waitlist', classes: 'bg-gray-100 text-gray-700 border-gray-300' },
  approved: { label: 'Approved', classes: 'bg-emerald-100 text-emerald-800 border-emerald-200' },
  declined: { label: 'Declined', classes: 'bg-rose-100 text-rose-800 border-rose-200' },
  expired: { label: 'Expired', classes: 'bg-gray-100 text-gray-500 border-gray-200' },
  // Not statuses, but shown with the same pill: a double booking, and the event type
  // (an outside organizer in orange, a color no status uses).
  overlap: { label: 'Overlap', classes: 'bg-violet-100 text-violet-800 border-violet-200' },
  internal: { label: 'Internal', classes: 'bg-white text-gray-700 border-gray-300' },
  external: { label: 'External', classes: 'bg-orange-100 text-orange-800 border-orange-300' },
}
