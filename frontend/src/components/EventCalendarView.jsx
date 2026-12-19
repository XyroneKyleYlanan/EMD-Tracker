import FullCalendar from '@fullcalendar/react'
import dayGridPlugin from '@fullcalendar/daygrid'
import interactionPlugin from '@fullcalendar/interaction'
import { READINESS_HEX } from '../lib/readiness'
import { addDays } from '../lib/dates'
import { formatTimeRange } from '../lib/format'

const READINESS_LABEL = {
  green: 'On Track',
  yellow: 'At Risk',
  red: 'Critical',
  completed: 'Completed',
  scheduled: 'Scheduled',
  cancelled: 'Cancelled',
}

export default function EventCalendarView({ events, onSelect }) {
  const calendarEvents = events.map((event) => ({
    id: String(event.id),
    title: event.name,
    start: event.event_date,
    // FullCalendar treats an all-day event's end as exclusive, so a multi-day
    // event ending Oct 28 needs end = Oct 29 to cover the 28th.
    end: event.end_date && event.end_date !== event.event_date ? addDays(event.end_date, 1) : undefined,
    allDay: true,
    backgroundColor: READINESS_HEX[event.readiness] || READINESS_HEX.yellow,
    borderColor: READINESS_HEX[event.readiness] || READINESS_HEX.yellow,
    extendedProps: { event },
  }))

  return (
    <div className="bg-white rounded-xl border border-gray-200 p-4 fc-emd">
      <FullCalendar
        plugins={[dayGridPlugin, interactionPlugin]}
        initialView="dayGridMonth"
        events={calendarEvents}
        eventClick={(info) => onSelect(info.event.extendedProps.event)}
        height="auto"
        headerToolbar={{
          left: 'prev,next today',
          center: 'title',
          right: '',
        }}
        dayMaxEvents={3}
        eventDisplay="block"
        contentHeight={620}
        eventContent={(arg) => {
          const ev = arg.event.extendedProps.event
          const tooltip = `${ev.name}\n${formatTimeRange(ev.event_time, ev.end_time) || 'Time TBA'} · ${ev.location || 'Venue TBA'}\n${[ev.ongoing && 'Ongoing', READINESS_LABEL[ev.readiness]].filter(Boolean).join(' · ')}`
          return (
            <div
              title={tooltip}
              className="w-full px-1.5 py-0.5 text-[11px] font-medium text-white leading-tight truncate cursor-pointer"
            >
              {ev.name}
            </div>
          )
        }}
      />
    </div>
  )
}
