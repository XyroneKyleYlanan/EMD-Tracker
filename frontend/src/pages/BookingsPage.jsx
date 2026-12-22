import { useCallback, useEffect, useState } from 'react'
import api from '../lib/api'
import { useAuth } from '../contexts/auth'
import { useConfirm } from '../contexts/confirm'
import { useToast } from '../contexts/toast'
import LoadError from '../components/LoadError'
import ReadinessBadge from '../components/ReadinessBadge'
import ReasonDialog from '../components/ReasonDialog'
import Tabs from '../components/Tabs'
import { isPencil, oldestFirst, placeText, slotLines, slotText } from '../lib/bookings'
import { formatDateTime } from '../lib/format'
import { DECLINE_REASONS } from '../lib/options'

// How many answered bookings show at first, and how many "Show older" adds.
const STEP = 20

const NOTHING = {
  pencil: 'Nothing is waiting for approval.',
  waitlisted: 'Nobody is on a waitlist.',
  answered: 'No bookings have been answered yet.',
}

// What other departments asked for. Admins and officers answer; staff can look.
export default function BookingsPage() {
  const { user } = useAuth()
  const toast = useToast()
  const confirm = useConfirm()
  const canAnswer = user.role !== 'staff'
  const [bookings, setBookings] = useState(null)
  const [answeredTotal, setAnsweredTotal] = useState(0)
  const [limit, setLimit] = useState(STEP)
  const [loadError, setLoadError] = useState(null)
  const [tab, setTab] = useState('pencil')
  const [declining, setDeclining] = useState(null)

  const fetchBookings = useCallback(() => {
    api.get('/bookings', { params: { answered: limit } })
      .then((res) => { setBookings(res.data.bookings); setAnsweredTotal(res.data.answered_total); setLoadError(null) })
      .catch(setLoadError)
  }, [limit])

  useEffect(() => {
    fetchBookings()
  }, [fetchBookings])

  async function act(booking, action, question, done) {
    if (!(await confirm({ ...question, danger: false }))) return
    try {
      await api.post(`/bookings/${booking.id}/${action}`)
      toast.success(done)
    } catch (err) {
      toast.error(err.response?.data?.message || 'That didn\'t work. Try again.')
    }
    fetchBookings()
  }

  const approve = (booking) => act(booking, 'approve', {
    title: booking.changes ? 'Approve this change?' : 'Approve this booking?',
    details: [`${booking.name} · ${booking.department}`, ...slotLines(booking)],
    message: booking.nearby.length > 0 && <Nearby slots={booking.nearby} />,
    action: 'Approve',
  }, booking.changes ? `"${booking.name}" moved to its new slot.` : `"${booking.name}" is now on the Schedule.`)

  const choose = (booking) => act(booking, 'choose', {
    title: `Give this slot to ${booking.department}?`,
    details: [booking.name, ...slotLines(booking)],
    message: `${booking.behind.map((b) => b.name.replace('Pencil booked by ', '')).join(', ')} goes back to the waitlist. You still approve the booking after this.`,
    action: 'Give the slot',
  }, `${booking.department} now holds the slot.`)

  const all = bookings || []
  const lists = {
    // Oldest first: they've waited the longest.
    pencil: all.filter((b) => b.status === 'pencil').sort(oldestFirst),
    waitlisted: all.filter((b) => b.status === 'waitlisted').sort((a, b) => a.event_date.localeCompare(b.event_date) || oldestFirst(a, b)),
    answered: all.filter((b) => !['pencil', 'waitlisted'].includes(b.status)),
  }
  const count = (key) => (bookings ? ` (${lists[key].length})` : '')

  return (
    <div className="max-w-4xl mx-auto">
      <div className="mb-6">
        <h1 className="text-2xl md:text-3xl font-semibold text-gray-900">Bookings</h1>
        <p className="text-sm text-gray-500 mt-1">What other departments asked for{!canAnswer && ' · View only'}</p>
      </div>

      <Tabs
        label="Show"
        value={tab}
        onChange={setTab}
        tabs={[
          { value: 'pencil', label: `To approve${count('pencil')}` },
          { value: 'waitlisted', label: `Waitlist${count('waitlisted')}` },
          { value: 'answered', label: 'Answered' },
        ]}
        className="mb-4"
      />

      {loadError ? (
        <LoadError error={loadError} onRetry={() => { setLoadError(null); fetchBookings() }} />
      ) : !bookings ? (
        <div className="h-40 bg-white rounded-xl border border-gray-200 animate-pulse" />
      ) : lists[tab].length === 0 ? (
        <div className="bg-white rounded-xl border border-gray-200 border-dashed p-10 text-center text-sm text-gray-500">{NOTHING[tab]}</div>
      ) : (
        <ul className="bg-white rounded-xl border border-gray-200 divide-y divide-gray-100">
          {lists[tab].map((booking) => (
            <li key={booking.id} className="px-4 py-3 flex flex-wrap items-start justify-between gap-x-4 gap-y-3">
              <Details booking={booking} />
              {tab === 'answered' ? (
                <ReadinessBadge readiness={booking.status} size="sm" />
              ) : canAnswer && (
                <div className="flex items-center gap-2 flex-shrink-0">
                  <button type="button" onClick={() => setDeclining(booking)} className="text-sm text-gray-600 hover:bg-gray-100 px-3 py-1.5 rounded-lg transition">Decline</button>
                  {tab === 'pencil' ? (
                    <button type="button" onClick={() => approve(booking)} className="text-sm bg-neu-green hover:bg-neu-green-dark text-white px-3.5 py-1.5 rounded-lg font-medium transition">Approve</button>
                  ) : (
                    // An approved event has to be cancelled or moved first, so there's nothing to give yet.
                    booking.behind.length > 0 && booking.behind.every(isPencil) && (
                      <button type="button" onClick={() => choose(booking)} className="text-sm border border-gray-300 bg-white hover:bg-gray-50 text-gray-700 px-3.5 py-1.5 rounded-lg font-medium transition">Give the slot</button>
                    )
                  )}
                </div>
              )}
            </li>
          ))}
        </ul>
      )}

      {tab === 'answered' && !loadError && lists.answered.length < answeredTotal && (
        <div className="mt-3 flex items-center justify-between gap-3 text-xs text-gray-500">
          {lists.answered.length} of {answeredTotal} shown
          <button type="button" onClick={() => setLimit(limit + STEP)} className="font-medium text-neu-green hover:underline py-1">Show older</button>
        </div>
      )}

      {declining && (
        <ReasonDialog
          title={declining.changes ? 'Decline this change?' : 'Decline this booking?'}
          message={`${declining.department} will see your reason${declining.changes ? ', and the event keeps its slot' : declining.waiting.length ? `, and ${declining.waiting[0]} is next in line` : ''}.`}
          reasons={DECLINE_REASONS}
          action="Decline"
          onClose={() => setDeclining(null)}
          onSend={async (reason) => {
            await api.post(`/bookings/${declining.id}/decline`, { reason })
            setDeclining(null)
            toast.success('Booking declined.')
            fetchBookings()
          }}
        />
      )}
    </div>
  )
}

// What else is on in the same building. It never blocks: the EMD knows the rooms.
function Nearby({ slots }) {
  return (
    <>
      <span className="block font-medium text-gray-900">Also booked nearby at that time:</span>
      <span className="block max-h-48 overflow-y-auto overscroll-contain text-xs">
        {slots.map((slot, i) => (
          <span key={i} className="block mt-2">
            <span className="block text-gray-900">{[slot.name, slot.department, slot.pencil && 'Pencil booked'].filter(Boolean).join(' · ')}</span>
            {slotText(slot)}
          </span>
        ))}
      </span>
    </>
  )
}

function Details({ booking }) {
  return (
    <div className="min-w-0 flex-1 basis-72">
      <div className="text-sm font-medium text-gray-900 break-words">
        {booking.name} <span className="font-normal text-gray-500">· {booking.department}</span>
      </div>
      <div className="text-xs text-gray-700 mt-0.5">{booking.changes && 'Move to '}{slotText(booking)}</div>
      {booking.changes && booking.status === 'pencil' && <div className="text-xs text-gray-500 mt-0.5">Now {slotText(booking.changes)}</div>}
      {booking.description && <p className="text-xs text-gray-600 mt-1 whitespace-pre-wrap break-words">{booking.description}</p>}
      {booking.status === 'waitlisted' && <div className="text-xs text-gray-700 mt-1">{placeText(booking)}</div>}
      {booking.waiting.length > 0 && <div className="text-xs text-gray-700 mt-1">{booking.waiting.length} waiting: {booking.waiting.join(', ')}</div>}
      {booking.reason && <div className="text-xs text-gray-700 mt-1 break-words">Reason: {booking.reason}</div>}
      <div className="text-xs text-gray-500 mt-1">
        {booking.answered_at
          ? `Answered by ${booking.answered_by || 'a deleted account'}, ${formatDateTime(booking.answered_at)}`
          : `Sent by ${booking.requested_by || 'a deleted account'}, ${formatDateTime(booking.created_at)}`}
      </div>
    </div>
  )
}
