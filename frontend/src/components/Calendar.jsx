import { useEffect, useRef } from 'react'
import { ChevronRightIcon } from './icons'
import { addDays, addMonths, today, weeksOf } from '../lib/dates'
import { formatDateLong, formatMonthYear } from '../lib/format'

const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']
const STEPS = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }

/**
 * One month to choose a day from. `busy` lists the days that get a dot, and
 * days before `min` can't be chosen. The arrow keys move between days.
 */
export default function Calendar({ value, onChange, month, onMonth, min, busy = [], autoFocus = false }) {
  const gridRef = useRef(null)
  const focusNext = useRef(autoFocus ? value || today() : null)
  const now = today()
  // The one day the Tab key stops at.
  const stop = value?.startsWith(month) ? value : now.startsWith(month) ? now : `${month}-01`

  useEffect(() => {
    if (!focusNext.current) return
    gridRef.current.querySelector(`[data-day="${focusNext.current}"]`)?.focus({ preventScroll: true })
    focusNext.current = null
  }, [month])

  function handleKeyDown(e) {
    const step = STEPS[e.key]
    const day = e.target.dataset.day
    if (!step || !day) return
    e.preventDefault()
    const next = addDays(day, step)
    if (next.startsWith(month)) {
      gridRef.current.querySelector(`[data-day="${next}"]`).focus()
    } else {
      focusNext.current = next
      onMonth(next.slice(0, 7))
    }
  }

  return (
    <div>
      <div className="flex items-center justify-between gap-2 mb-2">
        <MonthButton label="Previous month" onClick={() => onMonth(addMonths(month, -1))} disabled={min && month <= min.slice(0, 7)} back />
        <div className="text-sm font-semibold text-gray-900" aria-live="polite">{formatMonthYear(`${month}-01`)}</div>
        <MonthButton label="Next month" onClick={() => onMonth(addMonths(month, 1))} />
      </div>
      <div className="grid grid-cols-7 text-center text-[11px] font-medium text-gray-500" aria-hidden="true">
        {WEEKDAYS.map((name) => <div key={name} className="py-1">{name}</div>)}
      </div>
      <div ref={gridRef} onKeyDown={handleKeyDown} className="grid grid-cols-7 gap-0.5">
        {weeksOf(month).flat().map((day, i) => {
          if (!day) return <div key={i} />
          const chosen = day === value
          const past = min && day < min
          return (
            <button
              key={day}
              type="button"
              data-day={day}
              // Past days stay reachable with the arrow keys, but can't be chosen.
              aria-disabled={past || undefined}
              onClick={() => !past && onChange(day)}
              tabIndex={day === stop ? 0 : -1}
              aria-pressed={chosen}
              aria-label={`${formatDateLong(day)}${busy.includes(day) ? ', has bookings' : ''}`}
              className={`relative h-10 rounded-lg text-sm transition focus:outline-none focus-visible:ring-2 focus-visible:ring-neu-green ${
                chosen ? 'bg-neu-green text-white font-semibold'
                  : past ? 'text-gray-300 cursor-not-allowed'
                    : `hover:bg-gray-100 ${day === now ? 'font-semibold text-neu-green' : 'text-gray-900'}`
              }`}
            >
              {Number(day.slice(8))}
              {busy.includes(day) && (
                <span className={`absolute bottom-1 left-1/2 -translate-x-1/2 h-1 w-1 rounded-full ${chosen ? 'bg-white' : past ? 'bg-gray-300' : 'bg-gray-500'}`} />
              )}
            </button>
          )
        })}
      </div>
    </div>
  )
}

function MonthButton({ label, back = false, ...props }) {
  return (
    <button
      type="button"
      aria-label={label}
      {...props}
      className="p-1.5 rounded-lg text-gray-500 hover:bg-gray-100 transition focus:outline-none focus-visible:ring-2 focus-visible:ring-neu-green disabled:opacity-30 disabled:hover:bg-transparent"
    >
      <ChevronRightIcon width={18} height={18} className={back ? 'rotate-180' : ''} />
    </button>
  )
}
