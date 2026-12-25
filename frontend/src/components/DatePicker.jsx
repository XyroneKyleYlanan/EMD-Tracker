import { useState } from 'react'
import { createPortal } from 'react-dom'
import Calendar from './Calendar'
import { CalendarIcon } from './icons'
import { today } from '../lib/dates'
import { formatDateShort } from '../lib/format'
import { useDropdown } from '../lib/useDropdown'

// The app's one date field, used instead of the browser's so it looks the same everywhere.
export default function DatePicker({ id, label, value, onChange, min, startAt }) {
  const { open, place, show, close, buttonRef, panelRef } = useDropdown({ minWidth: 304, room: 370, modal: true })
  const [month, setMonth] = useState('')

  function toggle() {
    if (open) return close()
    setMonth((value || startAt || today()).slice(0, 7))
    show()
  }

  return (
    <>
      <button
        ref={buttonRef}
        id={id}
        type="button"
        onClick={toggle}
        aria-haspopup="dialog"
        aria-expanded={open}
        aria-label={`${label}: ${value ? formatDateShort(value) : 'Choose a date'}`}
        className="w-full inline-flex items-center justify-between gap-2 px-3 py-2 border border-gray-300 rounded-lg bg-white text-base md:text-sm text-left text-gray-900 transition focus:outline-none focus-visible:ring-2 focus-visible:ring-neu-green"
      >
        <span className={`truncate ${value ? '' : 'text-gray-500'}`}>{value ? formatDateShort(value) : 'Choose a date'}</span>
        <CalendarIcon width={15} height={15} className="flex-shrink-0 text-gray-500" />
      </button>

      {open && createPortal(
        // Clicks stay here: React would otherwise pass them on to the row or window around the button.
        <div onClick={(e) => e.stopPropagation()}>
          <div className="fixed inset-0 z-[60]" onClick={() => close()}></div>
          <div ref={panelRef} role="dialog" aria-label={label} style={place} className="fixed z-[60] overflow-y-auto bg-white border border-gray-200 rounded-lg shadow-lg p-3">
            <Calendar value={value} month={month} onMonth={setMonth} min={min} onChange={(day) => { close(true); onChange(day) }} autoFocus />
          </div>
        </div>,
        document.body
      )}
    </>
  )
}
