import { useEffect, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import api from '../lib/api'
import { useConfirm } from '../contexts/confirm'
import { useToast } from '../contexts/toast'
import Calendar from '../components/Calendar'
import ClashWarning from '../components/ClashWarning'
import DatePicker from '../components/DatePicker'
import { Field, inputClass } from '../components/Dialog'
import LoadError from '../components/LoadError'
import ReadinessBadge from '../components/ReadinessBadge'
import Select from '../components/Select'
import TimeInput from '../components/TimeInput'
import { CheckIcon } from '../components/icons'
import { hasStarted, slotLines, slotText } from '../lib/bookings'
import { addDays, today } from '../lib/dates'
import { formatDateLong, formatTimeRange } from '../lib/format'
import { venueChoices } from '../lib/options'
import { useClashes } from '../lib/useClashes'

const EMPTY = { venue_id: '', venue_details: '', event_date: '', end_date: '', event_time: '', end_time: '', name: '', description: '' }

function formFrom(booking) {
  return {
    venue_id: String(booking.venue_id ?? ''),
    venue_details: booking.venue_details || '',
    event_date: booking.event_date,
    end_date: booking.end_date && booking.end_date !== booking.event_date ? booking.end_date : '',
    event_time: booking.event_time?.slice(0, 5) || '',
    end_time: booking.end_time?.slice(0, 5) || '',
    name: booking.name,
    description: booking.description || '',
  }
}

// Book a venue, or (with an id in the address) change a booking.
export default function BookVenuePage() {
  const { id } = useParams()
  const [venues, setVenues] = useState(null)
  const [booking, setBooking] = useState(null)
  const [loadError, setLoadError] = useState(null)

  function load() {
    Promise.all([api.get('/venues'), id ? api.get('/bookings') : null])
      .then(([list, mine]) => {
        setVenues(venueChoices(list.data.venues || [], list.data.buildings || []))
        setBooking(mine?.data.bookings.find((b) => String(b.id) === id) ?? null)
        setLoadError(null)
      })
      .catch(setLoadError)
  }

  useEffect(() => {
    load()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [id])

  const changeable = !id || ['pencil', 'approved'].includes(booking?.status)

  return (
    <div className="max-w-4xl mx-auto">
      <div className="mb-6">
        <h1 className="text-2xl md:text-3xl font-semibold text-gray-900">{id ? 'Change booking' : 'Book a venue'}</h1>
        <p className="text-sm text-gray-500 mt-1">
          {!id ? 'Choose a free time. The EMD approves every booking.'
            : booking?.status === 'approved' ? `It keeps its slot until the EMD agrees: ${slotText(booking)}`
              : booking ? `Now: ${slotText(booking)}` : ' '}
        </p>
      </div>
      {loadError ? (
        <LoadError error={loadError} onRetry={() => { setLoadError(null); load() }} />
      ) : !venues ? (
        <div className="h-96 bg-white rounded-xl border border-gray-200 animate-pulse" />
      ) : !changeable ? (
        <div className="bg-white rounded-xl border border-gray-200 border-dashed p-10 text-center text-sm text-gray-500">
          This booking can&apos;t be changed anymore. <Link to="/department" className="font-medium text-neu-green hover:underline">My bookings</Link>
        </div>
      ) : (
        <BookingForm key={booking?.id ?? 'new'} booking={booking} venues={venues} />
      )}
    </div>
  )
}

function BookingForm({ booking, venues }) {
  const navigate = useNavigate()
  const toast = useToast()
  const confirm = useConfirm()
  const [form, setForm] = useState(() => (booking ? formFrom(booking) : EMPTY))
  const [multiDay, setMultiDay] = useState(!!form.end_date)
  const [month, setMonth] = useState((form.event_date || today()).slice(0, 7))
  const [availability, setAvailability] = useState({ key: null, days: {} })
  const [errors, setErrors] = useState({})
  const [sending, setSending] = useState(false)
  const [tries, setTries] = useState(0)

  const approved = booking?.status === 'approved'
  const set = (field) => (value) => setForm((prev) => ({ ...prev, [field]: value }))
  const typed = (field) => (e) => set(field)(e.target.value)

  // The month's taken hours at this venue.
  const key = form.venue_id && `${form.venue_id} ${month}`
  useEffect(() => {
    if (!key) return
    let current = true
    const [venue_id, shown] = key.split(' ')
    api.get('/availability', { params: { venue_id, month: shown } })
      .then((res) => { if (current) setAvailability({ key, days: res.data.days }) })
      .catch(() => {})
    return () => { current = false }
  }, [key, tries])
  const days = availability.key === key ? availability.days : {}
  const known = availability.key === key && form.event_date.startsWith(month)
  const taken = days[form.event_date] || []

  const complete = form.venue_id && form.event_date && form.event_time && form.end_time && (!multiDay || form.end_date)
    // Times the server would refuse are never called free.
    && (form.end_time > form.event_time || (multiDay && form.end_date > form.event_date)) && !hasStarted(form)
  const { clashes, checked, setClashes } = useClashes(complete ? {
    venue_id: form.venue_id,
    venue_details: form.venue_details.trim(),
    event_date: form.event_date,
    end_date: multiDay ? form.end_date : '',
    event_time: form.event_time,
    end_time: form.end_time,
    ignore: booking?.event_id,
    ignore_booking: booking?.id,
  } : null)
  const isTaken = clashes.length > 0
  const unchanged = booking && JSON.stringify(form) === JSON.stringify(formFrom(booking))

  function question() {
    const venue = venues.find((v) => v.value === form.venue_id)?.label || ''
    const details = [form.name, ...slotLines({ ...form, end_date: multiDay ? form.end_date : '', location: `${venue} ${form.venue_details}`.trim() })]
    if (approved) return { title: 'Ask for this change?', details, message: 'The event keeps its current slot until the EMD agrees.', action: 'Ask for this change', danger: false }
    if (booking) return { title: 'Save these changes?', details, action: 'Save changes', danger: false }
    if (isTaken) return { title: 'Join the waitlist?', details, message: 'If the slot is freed, the first in line gets it.', action: 'Join the waitlist', danger: false }
    return { title: 'Send this booking?', details, message: 'The EMD will approve or decline it.', action: 'Send booking', danger: false }
  }

  async function submit(e) {
    e.preventDefault()
    // Asked here, before the question, so it never names half a booking.
    const missing = {
      ...(!form.venue_id && { venue_id: ['Choose a venue.'] }),
      ...(!form.event_date && { event_date: ['Choose a date.'] }),
      ...(!form.event_time && { event_time: ['Enter the start time.'] }),
      ...(!form.end_time && { end_time: ['Enter the end time.'] }),
    }
    if (Object.keys(missing).length) {
      setErrors(missing)
      return
    }
    if (multiDay && !form.end_date) {
      setErrors({ end_date: ['Choose the last day.'] })
      return
    }
    setErrors({})
    if (!(await confirm(question()))) return
    setSending(true)
    const data = {
      ...form,
      venue_id: form.venue_id ? Number(form.venue_id) : null,
      venue_details: form.venue_details.trim() || null,
      end_date: multiDay ? form.end_date : null,
      description: form.description.trim() || null,
    }
    try {
      if (booking) {
        await api.post(`/bookings/${booking.id}/change`, data)
        toast.success(approved ? 'Sent. The EMD will answer your change.' : 'Booking changed.')
      } else {
        const sent = (await api.post('/bookings', { ...data, waitlist: isTaken })).data.booking
        toast.success(sent.status === 'waitlisted' ? 'You\'re on the waitlist.' : 'Sent. The EMD will answer your booking.')
      }
      navigate('/department')
    } catch (err) {
      const { message, errors: fields, conflicts } = err.response?.data || {}
      if (conflicts) {
        // Someone was faster: show it as taken on both sides of the page.
        setClashes(conflicts)
        setTries((n) => n + 1)
        toast.error('Someone just booked this time.')
      } else {
        setErrors(fields || { _: [message || 'Could not send it. Try again.'] })
      }
      setSending(false)
    }
  }

  return (
    <form onSubmit={submit} className="bg-white rounded-xl border border-gray-200 grid lg:grid-cols-2 lg:divide-x divide-gray-200">
      <div className="p-5 md:p-6 space-y-5">
        <Field label="Venue" htmlFor="book-venue" error={errors.venue_id?.[0]}>
          <Select id="book-venue" value={form.venue_id} onChange={set('venue_id')} options={venues} placeholder="Choose a venue" />
        </Field>

        <div>
          <Calendar value={form.event_date} month={month} onMonth={setMonth} min={today()} onChange={set('event_date')} busy={Object.keys(days)} />
          {errors.event_date && <div className="text-xs text-rose-600 mt-1">{errors.event_date[0]}</div>}
        </div>

        {form.venue_id && form.event_date ? (
          <DayBookings day={form.event_date} taken={taken} known={known} />
        ) : (
          <p className="text-xs text-gray-500">{form.venue_id ? 'A dot means something is booked that day.' : 'Choose a venue to see which days are taken.'}</p>
        )}
      </div>

      <div className="p-5 md:p-6 space-y-4 border-t border-gray-200 lg:border-t-0 flex flex-col">
        {!approved && (
          <Field label="Event name" htmlFor="book-name" error={errors.name?.[0]}>
            <input id="book-name" type="text" required maxLength={255} value={form.name} onChange={typed('name')} className={inputClass} />
          </Field>
        )}

        <div className="grid grid-cols-2 gap-3">
          <Field label="Start time" htmlFor="book-start" error={errors.event_time?.[0]}>
            <TimeInput id="book-start" value={form.event_time} onChange={set('event_time')} className={inputClass} />
          </Field>
          <Field label="End time" htmlFor="book-end" error={errors.end_time?.[0]}>
            <TimeInput id="book-end" value={form.end_time} onChange={set('end_time')} className={inputClass} />
          </Field>
        </div>

        <div>
          <label className="inline-flex items-center gap-2 text-sm text-gray-600 cursor-pointer">
            <input
              type="checkbox"
              checked={multiDay}
              onChange={(e) => { setMultiDay(e.target.checked); set('end_date')(e.target.checked && form.event_date ? addDays(form.event_date, 1) : '') }}
              className="rounded-md border-gray-300 text-neu-green focus:ring-neu-green"
            />
            Runs for several days
          </label>
          {multiDay && (
            <div className="mt-3">
              <Field label="Until" htmlFor="book-until" error={errors.end_date?.[0]}>
                <DatePicker id="book-until" label="Until" value={form.end_date} min={form.event_date || today()} startAt={form.event_date} onChange={set('end_date')} />
              </Field>
            </div>
          )}
        </div>

        <Field label={<>Room / details <Optional /></>} htmlFor="book-room" error={errors.venue_details?.[0]} hint="Leave it blank to book the whole venue.">
          <input id="book-room" type="text" maxLength={255} value={form.venue_details} onChange={typed('venue_details')} placeholder="e.g. 504–507, 2nd floor lobby" className={inputClass} />
        </Field>

        {!approved && (
          <Field label={<>Description <Optional /></>} htmlFor="book-description" error={errors.description?.[0]}>
            <textarea id="book-description" rows={2} maxLength={2000} value={form.description} onChange={typed('description')} className={inputClass} />
          </Field>
        )}

        <ClashWarning
          clashes={clashes}
          intro={() => (booking ? 'This time is already booked. Choose another one.' : 'This time is already booked. Choose another one, or join the waitlist. If it\'s freed, the first in line gets it.')}
        />
        {errors._ && <div role="alert" className="p-3 bg-rose-50 border border-rose-200 rounded-lg text-sm text-rose-800">{errors._[0]}</div>}

        <div className="flex flex-wrap items-center justify-end gap-2 pt-2 !mt-auto">
          {checked && !isTaken && !unchanged && (
            <span role="status" className="mr-auto inline-flex items-center gap-1.5 whitespace-nowrap text-sm font-medium text-emerald-700">
              <CheckIcon width={15} height={15} /> Free at that time
            </span>
          )}
          <div className="flex items-center gap-2">
            <Link to="/department" className="text-sm text-gray-600 hover:bg-gray-100 px-3 py-2 rounded-lg transition">Cancel</Link>
            <button
              type="submit"
              disabled={sending || unchanged || (isTaken && !!booking)}
              className="text-sm bg-neu-green hover:bg-neu-green-dark text-white px-4 py-2 rounded-lg font-medium transition disabled:opacity-60"
            >
              {sending ? 'Sending...' : approved ? 'Ask for this change' : booking ? 'Save changes' : isTaken ? 'Join the waitlist' : 'Send booking'}
            </button>
          </div>
        </div>
      </div>
    </form>
  )
}

const Optional = () => <span className="text-gray-500 font-normal">(optional)</span>

// What's already on that day, so a free time can be picked.
function DayBookings({ day, taken, known }) {
  return (
    <div className="border-t border-gray-100 pt-4">
      <div className="text-sm font-semibold text-gray-900">{formatDateLong(day)}</div>
      {taken.length > 0 ? (
        <ul className="mt-2 space-y-2">
          {taken.map((slot, i) => (
            <li key={i} className="flex items-start justify-between gap-3 text-xs">
              <div className="min-w-0">
                <div className="font-medium text-gray-900">{formatTimeRange(slot.from, slot.to) || 'All day'}</div>
                <div className="text-gray-500 break-words">{[slot.name, slot.department, slot.room].filter(Boolean).join(' · ')}</div>
              </div>
              {slot.pencil && <span className="flex-shrink-0"><ReadinessBadge readiness="pencil" size="sm" /></span>}
            </li>
          ))}
        </ul>
      ) : (
        <p className="mt-1 text-xs text-gray-500">{known ? 'Nothing booked yet. Free all day.' : ' '}</p>
      )}
    </div>
  )
}
