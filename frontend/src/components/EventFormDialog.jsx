import { useEffect, useState } from 'react'
import api from '../lib/api'
import { useConfirm } from '../contexts/confirm'
import ClashWarning from './ClashWarning'
import DatePicker from './DatePicker'
import DepartmentSelect from './DepartmentSelect'
import Select from './Select'
import TimeInput from './TimeInput'
import { AlertIcon } from './icons'
import { slotLines } from '../lib/bookings'
import { addDays } from '../lib/dates'
import { formatDayMonth, formatTime } from '../lib/format'
import { NEW_DEPARTMENT, NEW_VENUE, venueChoices } from '../lib/options'
import { useClashes } from '../lib/useClashes'
import { useCloseForm } from '../lib/useCloseForm'
import { useEscapeKey } from '../lib/useEscapeKey'
import { useKeepFocus } from '../lib/useKeepFocus'

const TYPED = '__typed'
// Remarks are short notes; the server allows the same length.
const REMARKS_MAX = 255

const EVENT_TYPES = [
  { value: 'internal', label: 'Internal', hint: 'An NEU event' },
  { value: 'external', label: 'External', hint: 'Organized by an outside group' },
]

// The fields that decide which venue and time an event holds.
const SLOT = ['venue_id', 'venue_details', 'event_date', 'end_date', 'event_time', 'end_time']

function initialForm(event) {
  return {
    name: event?.name || '',
    description: event?.description || '',
    event_type: event?.event_type || 'internal',
    department: event?.department || '',
    // Older events can have a typed department that isn't on the list.
    department_id: event?.department_id ? String(event.department_id) : event?.department ? TYPED : '',
    event_date: event?.event_date || '',
    end_date: event?.end_date || '',
    event_time: event?.event_time?.slice(0, 5) || '',
    end_time: event?.end_time?.slice(0, 5) || '',
    venue_id: event?.venue_id ? String(event.venue_id) : '',
    venue_details: event?.venue_details || '',
    control_number: event?.control_number || '',
    remarks: event?.remarks || '',
    needs_preparation: event?.needs_preparation ?? false,
    cancelled: event?.status === 'cancelled',
    rescheduled: null,
  }
}

// Mount this only while it's open (parents render it conditionally), so every
// opening starts from the event it was given. A new one can start filled in.
export default function EventFormDialog({ event, start, onClose, onSaved }) {
  const [form, setForm] = useState(() => initialForm(event ?? start))
  // Most events are one day, so "Until" only shows when it's needed, and
  // unticking it really clears the end date.
  const [multiDay, setMultiDay] = useState(() => !!form.end_date && form.end_date !== form.event_date)
  const [venues, setVenues] = useState([])
  const [buildings, setBuildings] = useState([])
  const [newVenue, setNewVenue] = useState({ name: '', building_id: '' })
  const [venueError, setVenueError] = useState(null)
  const [errors, setErrors] = useState({})
  const [submitting, setSubmitting] = useState(false)
  const confirm = useConfirm()

  const close = useCloseForm(form, onClose)
  useEscapeKey(close)
  const windowRef = useKeepFocus()

  useEffect(() => {
    api.get('/venues').then((res) => {
      setVenues(res.data.venues || [])
      setBuildings(res.data.buildings || [])
    })
  }, [])

  // Double-booking check while the venue, date and time are being chosen.
  const venueChosen = form.venue_id && form.venue_id !== NEW_VENUE
  const { clashes } = useClashes(venueChosen && form.event_date && !form.cancelled ? {
    venue_id: form.venue_id,
    venue_details: form.venue_details.trim(),
    event_date: form.event_date,
    end_date: multiDay ? form.end_date : '',
    event_time: form.event_time,
    end_time: form.end_time,
    ignore: event?.id,
  } : null)

  function update(field, value) {
    setForm((prev) => ({ ...prev, [field]: value }))
  }

  function toggleMultiDay(checked) {
    setMultiDay(checked)
    update('end_date', checked ? form.end_date || (form.event_date ? addDays(form.event_date, 1) : '') : '')
  }

  async function addVenue() {
    setVenueError(null)
    try {
      const res = await api.post('/venues', {
        name: newVenue.name.trim(),
        building_id: newVenue.building_id ? Number(newVenue.building_id) : null,
      })
      const venue = res.data.venue
      setVenues((prev) => [...prev, venue].sort((a, b) => a.name.localeCompare(b.name)))
      update('venue_id', String(venue.id))
      setNewVenue({ name: '', building_id: '' })
    } catch (err) {
      setVenueError(err.response?.data?.errors?.name?.[0] || 'Could not add the venue.')
    }
  }

  // An outside organizer is typed; an NEU department comes from the list, or is typed when it's not on it.
  const typesDepartment = form.event_type === 'external' || form.department_id === TYPED
  const listed = !typesDepartment && form.department_id !== ''

  // A taken slot can't be saved. An event that already overlapped can still be
  // edited, as long as its date, time and place stay the same.
  const slotChanged = !event || event.status === 'cancelled' || SLOT.some((key) => form[key] !== initialForm(event)[key])
  const blocked = clashes.length > 0 && slotChanged

  // Changing when an existing event starts is either a reschedule or a fix.
  // Already-rescheduled events keep their original date either way.
  const moved = !!event && (form.event_date !== event.event_date || form.event_time !== (event.event_time?.slice(0, 5) || ''))
  const askReschedule = moved && !event.original_date

  // What the admin is about to do, with the slot as it will be on the Schedule.
  function question() {
    const venue = venues.find((v) => String(v.id) === form.venue_id)?.name || ''
    const details = [form.name, ...slotLines({ ...form, end_date: multiDay ? form.end_date : '', location: `${venue} ${form.venue_details}`.trim() })]
    const wasCancelled = event?.status === 'cancelled'
    if (!event) return { title: 'Add this event?', details, action: 'Add event', danger: false }
    if (form.cancelled && !wasCancelled) {
      return { title: 'Cancel this event?', details, message: 'It stays on the Schedule, marked cancelled, and its slot becomes free for others.', action: 'Cancel event', dismiss: 'Keep it' }
    }
    if (wasCancelled && !form.cancelled) return { title: 'Restore this event?', details, message: 'It takes its slot back.', action: 'Restore', danger: false }
    return { title: 'Save these changes?', details, action: 'Save changes', danger: false }
  }

  async function handleSubmit(e) {
    e.preventDefault()
    const missing = {
      ...(!form.event_date && { event_date: ['Choose a date.'] }),
      ...(multiDay && !form.end_date && { end_date: ['Choose the last day.'] }),
      ...(askReschedule && form.rescheduled === null && { rescheduled: ['Choose whether the event was moved or the date was entered wrong.'] }),
    }
    if (Object.keys(missing).length) {
      setErrors(missing)
      return
    }
    setErrors({})
    if (!(await confirm(question()))) return
    setSubmitting(true)
    try {
      const payload = {
        name: form.name,
        description: form.description || null,
        event_type: form.event_type,
        department: listed ? null : (typesDepartment && form.department.trim()) || null,
        department_id: listed ? Number(form.department_id) : null,
        event_date: form.event_date,
        end_date: multiDay && form.end_date ? form.end_date : null,
        event_time: form.event_time || null,
        end_time: form.end_time || null,
        venue_id: form.venue_id && form.venue_id !== NEW_VENUE ? Number(form.venue_id) : null,
        venue_details: form.venue_details.trim() || null,
        control_number: form.control_number.trim() || null,
        remarks: form.remarks.trim() || null,
        needs_preparation: form.needs_preparation,
      }
      if (event) payload.cancelled = form.cancelled
      if (moved) payload.rescheduled = askReschedule ? form.rescheduled : true
      const res = event
        ? await api.put(`/events/${event.id}`, payload)
        : await api.post('/events', payload)
      onSaved(res.data.event)
    } catch (err) {
      setErrors(err.response?.data?.errors || { _: [err.response?.data?.message || 'Failed to save.'] })
    } finally {
      setSubmitting(false)
    }
  }

  const venueOptions = [
    { value: '', label: 'Other / not listed (type it below)' },
    ...venueChoices(venues, buildings),
    { value: NEW_VENUE, label: '+ Add a new venue…', group: ' ' },
  ]
  const input = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-neu-green focus:border-transparent'

  return (
    <div className="fixed inset-0 z-40 flex items-start md:items-center justify-center p-4 md:p-6">
      <div className="fixed inset-0 bg-black/40" onClick={close}></div>

      <div ref={windowRef} role="dialog" aria-modal="true" tabIndex={-1} aria-label={event ? 'Edit event' : 'New event'} className="relative bg-white rounded-xl shadow-xl w-full max-w-lg max-h-full flex flex-col outline-none">
        <header className="px-6 py-4 border-b border-gray-200">
          <h2 className="text-lg font-semibold text-gray-900">
            {event ? 'Edit event' : 'New event'}
          </h2>
        </header>

        <form id="event-form" onSubmit={handleSubmit} className="flex-1 overflow-y-auto px-6 py-5 space-y-4">
          <Field label="Event" htmlFor="event-name" error={errors.name?.[0]}>
            <input id="event-name" type="text" required value={form.name} onChange={(e) => update('name', e.target.value)} className={input} />
          </Field>

          <Field label="Type" error={errors.event_type?.[0]}>
            <div className="grid grid-cols-2 gap-2" role="radiogroup" aria-label="Event type">
              {EVENT_TYPES.map((t) => (
                <button
                  key={t.value}
                  type="button"
                  role="radio"
                  aria-checked={form.event_type === t.value}
                  onClick={() => update('event_type', t.value)}
                  className={`text-left px-3 py-2 rounded-lg border transition ${
                    form.event_type === t.value ? 'border-neu-green bg-emerald-50/60 ring-1 ring-neu-green' : 'border-gray-300 hover:bg-gray-50'
                  }`}
                >
                  <span className="block text-sm font-medium text-gray-900">{t.label}</span>
                  <span className="block text-xs text-gray-500">{t.hint}</span>
                </button>
              ))}
            </div>
          </Field>

          {form.event_type === 'internal' && (
            <Field label="Department" htmlFor="event-department" error={errors.department_id?.[0]} optional>
              <DepartmentSelect
                id="event-department"
                value={form.department_id}
                onChange={(value) => update('department_id', value)}
                current={event?.department_id}
                extra={[{ value: '', label: 'None' }, { value: TYPED, label: 'Other / not listed (type it below)' }]}
              />
            </Field>
          )}

          {typesDepartment && (
            <Field label={form.event_type === 'external' ? 'Organizer' : 'Department name'} htmlFor="event-organizer" error={errors.department?.[0]} optional>
              <input
                id="event-organizer"
                type="text"
                value={form.department}
                onChange={(e) => update('department', e.target.value)}
                placeholder={form.event_type === 'external' ? "e.g. the organization's name" : 'e.g. Student Council'}
                className={input}
              />
            </Field>
          )}

          <div>
            <div className="grid md:grid-cols-2 gap-3">
              <Field label="Date" htmlFor="event-date" error={errors.event_date?.[0]}>
                <DatePicker id="event-date" label="Date" value={form.event_date} onChange={(day) => update('event_date', day)} />
              </Field>
              {multiDay && (
                <Field label="Until" htmlFor="event-until" error={errors.end_date?.[0]}>
                  <DatePicker id="event-until" label="Until" value={form.end_date} min={form.event_date} startAt={form.event_date} onChange={(day) => update('end_date', day)} />
                </Field>
              )}
            </div>
            <label className="mt-2 inline-flex items-center gap-2 text-sm text-gray-600 cursor-pointer">
              <input
                type="checkbox"
                checked={multiDay}
                onChange={(e) => toggleMultiDay(e.target.checked)}
                className="rounded-md border-gray-300 text-neu-green focus:ring-neu-green"
              />
              Runs for several days
            </label>
          </div>

          {askReschedule && (
            <div className="p-3 bg-blue-50/60 border border-blue-100 rounded-lg">
              <div className="text-sm font-medium text-gray-900">The start date or time changed. Was the event rescheduled?</div>
              <div className="mt-2 space-y-1.5">
                <Choice
                  checked={form.rescheduled === true}
                  onChange={() => update('rescheduled', true)}
                  label="Yes, it was moved"
                  hint={`It will show "Rescheduled from ${formatDayMonth(event.event_date)}${form.event_date === event.event_date && event.event_time ? `, ${formatTime(event.event_time)}` : ''}".`}
                />
                <Choice
                  checked={form.rescheduled === false}
                  onChange={() => update('rescheduled', false)}
                  label="No, I'm correcting a mistake"
                  hint="The date or time was entered wrong."
                />
              </div>
              {errors.rescheduled && <div className="text-xs text-rose-600 mt-1.5">{errors.rescheduled[0]}</div>}
            </div>
          )}

          {/* "Clear" takes the place of "(optional)": a phone has no room for both, and the label would wrap. */}
          <div className="grid grid-cols-2 gap-3">
            <Field
              label="Start time"
              htmlFor="event-start"
              error={errors.event_time?.[0]}
              optional={!form.event_time}
              action={form.event_time && <ClearButton onClick={() => update('event_time', '')} />}
            >
              <TimeInput id="event-start" value={form.event_time} onChange={(v) => update('event_time', v)} className={input} />
            </Field>
            <Field
              label="End time"
              htmlFor="event-end"
              error={errors.end_time?.[0]}
              optional={!form.end_time}
              action={form.end_time && <ClearButton onClick={() => update('end_time', '')} />}
            >
              <TimeInput id="event-end" value={form.end_time} onChange={(v) => update('end_time', v)} className={input} />
            </Field>
          </div>

          <Field label="Venue" htmlFor="event-venue" error={errors.venue_id?.[0]}>
            <Select id="event-venue" value={form.venue_id} onChange={(value) => update('venue_id', value)} options={venueOptions} />
          </Field>

          {form.venue_id === NEW_VENUE && (
            <div className="p-3 bg-gray-50 border border-gray-200 rounded-lg space-y-2">
              <div className="text-xs font-medium text-gray-600">New venue</div>
              <input
                type="text"
                value={newVenue.name}
                onChange={(e) => setNewVenue((v) => ({ ...v, name: e.target.value }))}
                placeholder="Venue name, e.g. CEA Building"
                aria-label="New venue name"
                className={input}
              />
              <Select
                label="New venue's building"
                value={newVenue.building_id}
                onChange={(value) => setNewVenue((v) => ({ ...v, building_id: value }))}
                options={[{ value: '', label: 'No building (shows in gray)' }, ...buildings.map((b) => ({ value: String(b.id), label: b.name }))]}
              />
              {venueError && <div className="text-xs text-rose-600">{venueError}</div>}
              <button
                type="button"
                onClick={addVenue}
                disabled={!newVenue.name.trim()}
                className="text-sm bg-white border border-gray-300 hover:bg-gray-100 px-3 py-1.5 rounded-lg font-medium disabled:opacity-50"
              >
                Add venue
              </button>
            </div>
          )}

          <Field
            label={form.venue_id ? 'Room / details' : 'Where'}
            htmlFor="event-where"
            error={errors.venue_details?.[0]}
            optional={!!form.venue_id && form.venue_id !== NEW_VENUE}
          >
            <input
              id="event-where"
              type="text"
              value={form.venue_details}
              onChange={(e) => update('venue_details', e.target.value)}
              placeholder={form.venue_id ? 'e.g. 504–507, 2nd floor lobby' : 'e.g. Main gate'}
              className={input}
            />
          </Field>

          <ClashWarning
            clashes={clashes}
            intro={() => (blocked ? 'This venue is already booked at that time. Choose another time or venue.' : 'This already overlaps with another booking. Move one of them to fix it.')}
          />

          <label className="flex items-start gap-2.5 p-3 bg-emerald-50/60 border border-emerald-100 rounded-lg cursor-pointer">
            <input
              type="checkbox"
              checked={form.needs_preparation}
              onChange={(e) => update('needs_preparation', e.target.checked)}
              className="mt-0.5 rounded-md border-gray-300 text-neu-green focus:ring-neu-green"
            />
            <span className="text-sm">
              <span className="font-medium text-gray-900">The EMD prepares this event</span>
              <span className="block text-xs text-gray-500 mt-0.5">
                Tracks its readiness (On Track / At Risk / Critical). Leave off for bookings the EMD only schedules.
              </span>
            </span>
          </label>

          <Field label="Description" htmlFor="event-description" error={errors.description?.[0]} optional>
            <textarea id="event-description" rows={2} maxLength={2000} value={form.description} onChange={(e) => update('description', e.target.value)} className={input} />
          </Field>

          <Field label="Control #" htmlFor="event-control" error={errors.control_number?.[0]} optional>
            <input id="event-control" type="text" value={form.control_number} onChange={(e) => update('control_number', e.target.value)} className={input} />
          </Field>

          <Field
            label="Remarks"
            htmlFor="event-remarks"
            error={errors.remarks?.[0]}
            optional
            action={<span className="text-xs text-gray-500">{form.remarks.length}/{REMARKS_MAX}</span>}
          >
            <textarea id="event-remarks" rows={2} maxLength={REMARKS_MAX} value={form.remarks} onChange={(e) => update('remarks', e.target.value)} className={input} />
          </Field>

          {event && (
            <label className="flex items-center gap-2 cursor-pointer">
              <input
                type="checkbox"
                checked={form.cancelled}
                onChange={(e) => update('cancelled', e.target.checked)}
                className="rounded-md border-gray-300 text-rose-600 focus:ring-rose-500"
              />
              <span className="text-sm text-gray-700">This event is cancelled (it stays on the schedule, marked cancelled)</span>
            </label>
          )}

          {errors._ && (
            <div className="p-3 bg-rose-50 border border-rose-200 rounded-lg text-sm text-rose-800">
              {errors._[0]}
            </div>
          )}
        </form>

        <footer className="px-6 py-3 border-t border-gray-200 flex items-center justify-end gap-2">
          {/* Always in view, even when the full warning is scrolled out of sight. */}
          {clashes.length > 0 && (
            <span className="mr-auto inline-flex items-center gap-1.5 text-xs font-medium text-violet-700">
              <AlertIcon width={14} height={14} />
              {blocked ? 'Already booked at that time' : 'Overlaps with another booking'}
            </span>
          )}
          <button
            type="button"
            onClick={close}
            className="text-sm text-gray-600 hover:bg-gray-100 px-3 py-2 rounded-lg transition"
          >
            Cancel
          </button>
          <button
            type="submit"
            form="event-form"
            disabled={submitting || blocked || form.venue_id === NEW_VENUE || (!typesDepartment && form.department_id === NEW_DEPARTMENT)}
            className="text-sm bg-neu-green hover:bg-neu-green-dark text-white px-4 py-2 rounded-lg font-medium transition disabled:opacity-60"
          >
            {submitting ? 'Saving...' : event ? 'Save changes' : 'Add event'}
          </button>
        </footer>
      </div>
    </div>
  )
}

function Choice({ checked, onChange, label, hint }) {
  return (
    <label className="flex items-start gap-2 cursor-pointer">
      <input type="radio" name="rescheduled" checked={checked} onChange={onChange} className="mt-0.5 text-neu-green focus:ring-neu-green" />
      <span className="text-sm">
        <span className="text-gray-900">{label}</span>
        <span className="block text-xs text-gray-500">{hint}</span>
      </span>
    </label>
  )
}

function ClearButton({ onClick }) {
  return (
    <button type="button" onClick={onClick} className="text-xs font-medium text-gray-500 hover:text-rose-600">
      Clear
    </button>
  )
}

function Field({ label, htmlFor, error, optional, action, children }) {
  return (
    <div>
      <div className="flex items-baseline justify-between gap-2 mb-1">
        <label htmlFor={htmlFor} className="block text-sm font-medium text-gray-700">
          {label} {optional && <span className="text-gray-500 font-normal">(optional)</span>}
        </label>
        {action}
      </div>
      {children}
      {error && <div className="text-xs text-rose-600 mt-1">{error}</div>}
    </div>
  )
}
