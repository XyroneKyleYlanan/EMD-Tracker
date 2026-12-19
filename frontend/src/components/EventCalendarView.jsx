import FullCalendar from '@fullcalendar/react'
import dayGridPlugin from '@fullcalendar/daygrid'
import interactionPlugin from '@fullcalendar/interaction'
import { addDays } from '../lib/dates'
import { formatTimeRange } from '../lib/format'
import { BADGES, READINESS_HEX } from '../lib/readiness'

const LEGEND = ['green', 'yellow', 'red', 'scheduled', 'completed', 'cancelled']
// Days with more events than this keep each name on one line.
const ROOMY = 2

/**
 * A month of events, colored by readiness. The page keeps the month, so it's
 * still there after the events are loaded again.
 */
export default function EventCalendarView({ events, month, onMonth, onSelect }) {
  const perDay = {}
  for (const { event_date } of events) perDay[event_date] = (perDay[event_date] || 0) + 1

  const calendarEvents = events.map((event) => ({
    id: String(event.id),
    title: event.name,
    start: event.event_date,
    // FullCalendar treats an all-day event's end as exclusive, so a multi-day
    // event ending Oct 28 needs end = Oct 29 to cover the 28th.
    end: event.end_date && event.end_date !== event.event_date ? addDays(event.end_date, 1) : undefined,
    allDay: true,
    extendedProps: { event },
  }))

  return (
    <div className="bg-white rounded-xl border border-gray-200 p-4 fc-emd">
      <FullCalendar
        plugins={[dayGridPlugin, interactionPlugin]}
        initialView="dayGridMonth"
        initialDate={`${month}-01`}
        datesSet={({ view }) => onMonth(view.currentStart)}
        events={calendarEvents}
        eventClick={(info) => onSelect(info.event.extendedProps.event)}
        height="auto"
        headerToolbar={{
          left: 'prev,next today',
          center: 'title',
          right: '',
        }}
        fixedWeekCount={false}
        dayMaxEvents={3}
        dayPopoverFormat={{ weekday: 'long', month: 'long', day: 'numeric' }}
        eventDisplay="block"
        contentHeight={620}
        eventContent={(arg) => {
          const ev = arg.event.extendedProps.event
          const badge = BADGES[ev.readiness] || BADGES.yellow
          const tooltip = `${ev.name}\n${formatTimeRange(ev.event_time, ev.end_time) || 'Time TBA'} · ${ev.location || 'Venue TBA'}\n${[ev.ongoing && 'Ongoing', badge.label].filter(Boolean).join(' · ')}`
          return (
            <div title={tooltip} style={{ borderLeftColor: READINESS_HEX[ev.readiness] }} className={`w-full px-1.5 py-0.5 rounded-md border border-l-[3px] text-[11px] font-medium leading-snug cursor-pointer ${badge.classes} ${ev.readiness === 'cancelled' ? 'line-through' : ''}`}>
              <div className={perDay[ev.event_date] > ROOMY ? 'fc-name truncate' : 'fc-name line-clamp-2 whitespace-normal'}>{ev.name}</div>
            </div>
          )
        }}
      />
      <ul aria-label="What the colors mean" className="mt-4 flex flex-wrap items-center gap-x-4 gap-y-2 text-xs text-gray-600">
        {LEGEND.map((key) => (
          <li key={key} className="flex items-center gap-1.5">
            <span className="h-2.5 w-2.5 rounded-sm" style={{ backgroundColor: READINESS_HEX[key] }} />
            <span className={key === 'cancelled' ? 'line-through' : ''}>{BADGES[key].label}</span>
          </li>
        ))}
      </ul>
    </div>
  )
}
