import { useEffect, useRef, useState } from 'react'
import api from '../lib/api'
import { useAuth } from '../contexts/auth'
import { useConfirm } from '../contexts/confirm'
import { useToast } from '../contexts/toast'
import EventCalendarView from '../components/EventCalendarView'
import EventListView from '../components/EventListView'
import EventDetailDrawer from '../components/EventDetailDrawer'
import EventFormDialog from '../components/EventFormDialog'
import LoadError from '../components/LoadError'
import { deleteEventQuestion } from '../lib/bookings'
import { toIso, today } from '../lib/dates'
import Tabs from '../components/Tabs'
import { CalendarIcon, ChecklistIcon } from '../components/icons'

const VIEWS = [
  { value: 'calendar', label: 'Calendar', Icon: CalendarIcon },
  { value: 'list', label: 'List', Icon: ChecklistIcon },
]
const SHOWN = [
  { value: true, label: 'EMD-prepared' },
  { value: false, label: 'All events' },
]

export default function EventsPage() {
  const { user } = useAuth()
  const toast = useToast()
  const confirm = useConfirm()
  // The admin owns event details; officers prepare events from the drawer.
  const canEdit = user.role === 'admin'
  const canDelete = user.role === 'admin'
  const canFilter = user.role === 'admin' || user.role === 'officer'

  const [events, setEvents] = useState(null)
  const [month, setMonth] = useState(() => today().slice(0, 7))
  const [loading, setLoading] = useState(true)
  const [loadError, setLoadError] = useState(null)
  const [view, setView] = useState(() =>
    typeof window !== 'undefined' && window.matchMedia('(min-width: 768px)').matches
      ? 'calendar'
      : 'list'
  )
  const [selectedId, setSelectedId] = useState(null)
  const [formOpen, setFormOpen] = useState(false)
  const [editingEvent, setEditingEvent] = useState(null)
  // Most schedule entries are routine bookings, so the Events page starts on
  // the events the EMD prepares. The Schedule page lists everything.
  const [preparedOnly, setPreparedOnly] = useState(true)

  useEffect(() => {
    const mq = window.matchMedia('(min-width: 768px)')
    const handler = (e) => setView(e.matches ? 'calendar' : 'list')
    mq.addEventListener('change', handler)
    return () => mq.removeEventListener('change', handler)
  }, [])

  // Only the latest request may update the page, so switching quickly can't show the wrong events.
  const latestRequest = useRef(0)
  function loadEvents() {
    const params = !canFilter ? { mine: 1 } : preparedOnly ? { prepared: 1 } : {}
    const request = ++latestRequest.current
    const current = (update) => (value) => { if (request === latestRequest.current) update(value) }
    api.get('/events', { params })
      .then(current((res) => { setEvents(res.data.events || []); setLoadError(null) }))
      .catch(current(setLoadError))
      .finally(current(() => setLoading(false)))
  }

  function fetchEvents() {
    setLoading(true)
    loadEvents()
  }

  function choosePrepared(value) {
    setLoading(true)
    setPreparedOnly(value)
  }

  useEffect(() => {
    loadEvents()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [preparedOnly])

  function handleSelect(event) {
    setSelectedId(event.id)
  }

  function handleNew() {
    setEditingEvent(null)
    setFormOpen(true)
  }

  function handleEdit(event) {
    setSelectedId(null)
    setEditingEvent(event)
    setFormOpen(true)
  }

  async function handleDelete(event) {
    if (!(await confirm(deleteEventQuestion(event)))) return
    try {
      await api.delete(`/events/${event.id}`)
      toast.success(`Event "${event.name}" deleted.`)
      setSelectedId(null)
      fetchEvents()
    } catch {
      toast.error('Failed to delete event.')
    }
  }

  function handleSaved(savedEvent) {
    const wasEditing = !!editingEvent
    setFormOpen(false)
    setEditingEvent(null)
    fetchEvents()
    toast.success(wasEditing ? 'Event updated.' : `Event "${savedEvent?.name || ''}" added.`)
  }

  return (
    <div className="max-w-6xl mx-auto">
      <div className="flex items-start justify-between gap-4 mb-6">
        <div>
          <h1 className="text-2xl md:text-3xl font-semibold text-gray-900">Events</h1>
          <p className="text-sm text-gray-500 mt-1">
            {!canFilter
              ? 'Events where you have tasks. The Schedule shows every event.'
              : preparedOnly ? 'Events the EMD prepares, with their readiness.' : 'Plan and track EMD events.'}
          </p>
        </div>
        {canEdit && (
          <button
            onClick={handleNew}
            className="bg-neu-green hover:bg-neu-green-dark text-white text-sm font-medium px-4 py-2 rounded-lg transition flex-shrink-0"
          >
            + Add event
          </button>
        )}
      </div>

      <div className="flex flex-wrap items-center gap-2 mb-6">
        <div className="hidden md:block">
          <Tabs label="View" tabs={VIEWS} value={view} onChange={setView} />
        </div>
        {canFilter && <Tabs label="Show" tabs={SHOWN} value={preparedOnly} onChange={choosePrepared} />}
      </div>

      {loading && !events ? (
        <div className="bg-white rounded-xl border border-gray-200 p-10 animate-pulse">
          <div className="h-6 bg-gray-200 rounded-md w-1/4 mb-4"></div>
          <div className="h-64 bg-gray-100 rounded-md"></div>
        </div>
      ) : loadError ? (
        <LoadError error={loadError} onRetry={fetchEvents} />
      ) : (
        // While loading again, what's there stays in place, only dimmed.
        <div className={loading ? 'opacity-60' : ''}>
          {view === 'calendar'
            ? <EventCalendarView events={events} month={month} onMonth={(date) => setMonth(toIso(date).slice(0, 7))} onSelect={handleSelect} />
            : <EventListView events={events} onSelect={handleSelect} />}
        </div>
      )}

      {/* key gives each event a fresh drawer, so the previous event never flashes */}
      <EventDetailDrawer
        key={selectedId}
        eventId={selectedId}
        onClose={() => setSelectedId(null)}
        onEdit={handleEdit}
        onDelete={handleDelete}
        onChanged={fetchEvents}
        canEdit={canEdit}
        canDelete={canDelete}
      />

      {formOpen && (
        <EventFormDialog
          event={editingEvent}
          onClose={() => { setFormOpen(false); setEditingEvent(null); }}
          onSaved={handleSaved}
        />
      )}
    </div>
  )
}
