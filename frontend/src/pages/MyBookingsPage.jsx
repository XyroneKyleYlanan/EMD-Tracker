import { useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import api from '../lib/api'
import { useAuth } from '../contexts/auth'
import { useConfirm } from '../contexts/confirm'
import { useToast } from '../contexts/toast'
import DateTimeDisplay from '../components/DateTimeDisplay'
import LoadError from '../components/LoadError'
import ReadinessBadge from '../components/ReadinessBadge'
import ReasonDialog from '../components/ReasonDialog'
import RowButton from '../components/RowButton'
import { hasStarted, oldestFirst, ordinal, placeText, slotText } from '../lib/bookings'
import { googleCalendarUrl } from '../lib/calendar'
import { formatDateShort } from '../lib/format'
import { BACK_OUT_REASONS } from '../lib/options'

const OPEN = ['pencil', 'waitlisted']
const EARLIER_ROWS = 10

// Home for a department: its bookings, and what can still be done with each.
export default function MyBookingsPage() {
  const { user } = useAuth()
  const navigate = useNavigate()
  const toast = useToast()
  const confirm = useConfirm()
  const [bookings, setBookings] = useState(null)
  const [loadError, setLoadError] = useState(null)
  const [backingOut, setBackingOut] = useState(null)
  const [showAll, setShowAll] = useState(false)

  function fetchBookings() {
    api.get('/bookings')
      .then((res) => { setBookings(res.data.bookings); setLoadError(null) })
      .catch(setLoadError)
  }

  useEffect(() => {
    fetchBookings()
  }, [])

  async function cancel(booking, reason = null) {
    await api.post(`/bookings/${booking.id}/cancel`, { reason })
    fetchBookings()
  }

  async function askThenCancel(booking, question, done) {
    if (!(await confirm(question))) return
    try {
      await cancel(booking)
      toast.success(done)
    } catch (err) {
      toast.error(err.response?.data?.message || 'Could not cancel it. Try again.')
      fetchBookings()
    }
  }

  // A request to move an approved event shows under that event, not on its own row.
  const all = bookings || []
  const changeFor = (booking) => all
    .filter((other) => other.changes && other.changes.event_id === booking.event_id)
    .sort(oldestFirst).at(-1)
  const rows = all.filter((b) => !b.changes)
  const isAhead = (b) => OPEN.includes(b.status) || (b.status === 'approved' && b.event_status === 'upcoming')
  const byDate = (a, b) => `${a.event_date}${a.event_time}`.localeCompare(`${b.event_date}${b.event_time}`)
  const ahead = rows.filter(isAhead).sort(byDate)
  const earlier = rows.filter((b) => !isAhead(b)).sort((a, b) => oldestFirst(b, a))

  function actionsFor(booking) {
    if (booking.status === 'waitlisted') {
      return (
        <RowButton danger onClick={() => askThenCancel(booking, { title: 'Leave the waitlist?', message: `Your department loses its place in line for "${booking.name}".`, action: 'Leave' }, 'You left the waitlist.')}>
          Leave
        </RowButton>
      )
    }
    const asked = OPEN.includes(changeFor(booking)?.status)
    if (booking.status === 'approved' && hasStarted(booking)) return null
    return (
      <>
        {booking.status === 'approved' && <RowButton href={googleCalendarUrl(booking)}>Add to Google Calendar</RowButton>}
        {!asked && <RowButton onClick={() => navigate(`/department/bookings/${booking.id}/change`)}>Change</RowButton>}
        {booking.status === 'pencil' ? (
          <RowButton danger onClick={() => askThenCancel(booking, { title: 'Cancel this booking?', message: `"${booking.name}" gives up its slot.`, action: 'Cancel booking', dismiss: 'Keep it' }, 'Booking cancelled.')}>
            Cancel
          </RowButton>
        ) : (
          <RowButton danger onClick={() => setBackingOut(booking)}>Cancel</RowButton>
        )}
      </>
    )
  }

  return (
    <div className="max-w-4xl mx-auto">
      <div className="mb-2 flex flex-col md:flex-row md:items-start md:justify-between gap-3 md:gap-4">
        <div>
          <h1 className="text-2xl md:text-3xl font-semibold text-gray-900">Hello, {user.name}</h1>
          <Summary department={user.department} bookings={bookings && ahead} waiting={all.filter((b) => b.status === 'pencil').length} />
        </div>
        <DateTimeDisplay />
      </div>

      <div className="mt-8 mb-3 flex items-center justify-between gap-3">
        <h2 className="text-sm font-semibold text-gray-900">My bookings</h2>
        <Link to="/department/book" className="bg-neu-green hover:bg-neu-green-dark text-white text-sm font-medium px-4 py-2 rounded-lg transition">
          + Book a venue
        </Link>
      </div>

      {loadError ? (
        <LoadError error={loadError} onRetry={() => { setLoadError(null); fetchBookings() }} />
      ) : !bookings ? (
        <div className="h-40 bg-white rounded-xl border border-gray-200 animate-pulse" />
      ) : (
        <>
          {ahead.length === 0 ? (
            <div className="bg-white rounded-xl border border-gray-200 border-dashed p-10 text-center text-sm text-gray-500">
              No bookings coming up. Book a venue and the EMD will answer it.
            </div>
          ) : (
            <BookingList>
              {ahead.map((booking) => <BookingRow key={booking.id} booking={booking} change={changeFor(booking)} actions={actionsFor(booking)} onCancelChange={(change) => askThenCancel(change, { title: 'Take back this change?', message: 'The event keeps its current slot.', action: 'Take back' }, 'Change taken back.')} />)}
            </BookingList>
          )}

          {earlier.length > 0 && (
            <section className="mt-8">
              <h2 className="text-sm font-semibold text-gray-900 mb-3">Earlier</h2>
              <BookingList>
                {(showAll ? earlier : earlier.slice(0, EARLIER_ROWS)).map((booking) => <BookingRow key={booking.id} booking={booking} muted />)}
              </BookingList>
              {!showAll && earlier.length > EARLIER_ROWS && (
                <button type="button" onClick={() => setShowAll(true)} className="mt-3 text-xs font-medium text-neu-green hover:underline">
                  Show all {earlier.length}
                </button>
              )}
            </section>
          )}
        </>
      )}

      {backingOut && (
        <ReasonDialog
          title="Cancel this event?"
          message={`"${backingOut.name}" is already approved. The EMD will be told, and the next department in line gets the slot.`}
          reasons={BACK_OUT_REASONS}
          action="Cancel event"
          dismiss="Keep it"
          onClose={() => setBackingOut(null)}
          onSend={async (reason) => {
            await cancel(backingOut, reason)
            setBackingOut(null)
            toast.success('Event cancelled. The EMD has been told.')
          }}
        />
      )}
    </div>
  )
}

// The day in one plain paragraph, like the other Home pages.
function Summary({ department, bookings, waiting }) {
  if (!bookings) return <p className="text-sm text-gray-500 mt-1">{department?.name}</p>
  const n = (count) => <strong className="font-semibold text-gray-900">{count}</strong>
  const inLine = bookings.filter((b) => b.status === 'waitlisted').length
  const next = bookings.find((b) => b.status === 'approved')

  return (
    <p className="mt-2 max-w-3xl text-[15px] leading-relaxed text-gray-600">
      {department?.name} has {waiting === 0 ? 'nothing waiting for the EMD' : <>{n(waiting)} {waiting === 1 ? 'request' : 'requests'} waiting for the EMD</>}
      {inLine > 0 && <> and {n(inLine)} on the waitlist</>}.{' '}
      {next
        ? <>Your next event is <strong className="font-semibold text-gray-900">{next.name}</strong> on {formatDateShort(next.event_date)}.</>
        : <>No approved events are coming up.</>}
    </p>
  )
}

function BookingList({ children }) {
  return <ul className="bg-white rounded-xl border border-gray-200 divide-y divide-gray-100">{children}</ul>
}

function BookingRow({ booking, change, actions, muted = false, onCancelChange }) {
  const badge = booking.status === 'approved' && booking.event_status === 'completed' ? 'completed' : booking.status
  return (
    <li className="px-4 py-3 flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
      <div className="min-w-0 flex-1 basis-64">
        <div className={`text-sm font-medium break-words ${muted ? 'text-gray-600' : 'text-gray-900'}`}>{booking.name}</div>
        <div className="text-xs text-gray-500 mt-0.5">{slotText(booking)}</div>
        {booking.status === 'waitlisted' && <div className="text-xs text-gray-700 mt-1">{placeText(booking)}</div>}
        {booking.reason && <div className="text-xs text-gray-700 mt-1 break-words">Reason: {booking.reason}</div>}
        {OPEN.includes(change?.status) && (
          <div className="text-xs text-gray-700 mt-1">
            Asked to move to {slotText(change)}. {change.status === 'pencil' ? 'Waiting for the EMD.' : `That slot is taken, ${ordinal(change.place)} in line.`}{' '}
            <button type="button" onClick={() => onCancelChange(change)} className="font-medium text-neu-green hover:underline">Take back</button>
          </div>
        )}
        {change?.status === 'declined' && (
          <div className="text-xs text-gray-700 mt-1 break-words">The EMD declined moving it to {slotText(change)}: {change.reason}</div>
        )}
      </div>
      <div className="flex items-center gap-2 flex-shrink-0">
        <ReadinessBadge readiness={badge} size="sm" />
        {actions && <div className="flex items-center">{actions}</div>}
      </div>
    </li>
  )
}
