import { useEffect, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { useDropdown } from '../lib/useDropdown'
import { ChevronDownIcon, FilterIcon } from './icons'

const PANEL_WIDTH = 256
const LONG_LIST = 8

/**
 * A column header that opens its own filter, like a spreadsheet. The panel is
 * drawn over the page (not inside the table, which would cut it off).
 */
export default function ColumnFilter({ label, choices, selected, onChange }) {
  const { open, place, show, close, buttonRef, panelRef } = useDropdown({ minWidth: PANEL_WIDTH })
  const active = selected.length > 0

  return (
    <>
      <button
        ref={buttonRef}
        type="button"
        onClick={() => (open ? close() : show())}
        aria-haspopup="dialog"
        aria-expanded={open}
        aria-label={`Filter by ${label}${active ? `, ${selected.length} chosen` : ''}`}
        className={`group w-full flex items-center justify-between gap-1 px-2.5 py-2 uppercase tracking-wide font-semibold whitespace-nowrap transition focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-neu-green ${
          active ? 'text-neu-green' : open ? 'bg-gray-100' : 'hover:bg-gray-100'
        }`}
      >
        {label}
        {active
          ? <FilterIcon width={12} height={12} fill="currentColor" className="flex-shrink-0" />
          : <ChevronDownIcon width={12} height={12} className="flex-shrink-0 text-gray-400 group-hover:text-gray-600" />}
      </button>

      {open && createPortal(
        <div
          ref={panelRef}
          role="dialog"
          aria-label={`Filter by ${label}`}
          style={place}
          className="fixed z-30 flex flex-col bg-white border border-gray-200 rounded-lg shadow-lg"
        >
          <FilterChoices choices={choices} selected={selected} onChange={onChange} autoFocus />
        </div>,
        document.body
      )}
    </>
  )
}

/**
 * The tick list itself, also used by the phone's filter window. Long lists get
 * their own search box.
 */
export function FilterChoices({ choices, selected, onChange, autoFocus = false }) {
  const [query, setQuery] = useState('')
  const listRef = useRef(null)
  const long = choices.length > LONG_LIST
  const wanted = query.trim().toLowerCase()
  const shown = wanted ? choices.filter((c) => c.label.toLowerCase().includes(wanted)) : choices

  useEffect(() => {
    if (autoFocus) listRef.current?.querySelector('input')?.focus({ preventScroll: true })
  }, [autoFocus])

  function toggle(value) {
    onChange(selected.includes(value) ? selected.filter((v) => v !== value) : [...selected, value])
  }

  return (
    <div ref={listRef} className="flex flex-col min-h-0">
      {long && (
        <div className="p-2 border-b border-gray-100">
          <input
            type="search"
            value={query}
            onChange={(e) => setQuery(e.target.value)}
            placeholder="Search"
            aria-label="Search the choices"
            className="w-full px-2.5 py-1.5 border border-gray-300 rounded-md text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-neu-green focus:border-transparent"
          />
        </div>
      )}
      <div className="overflow-y-auto overscroll-contain max-h-72 py-1">
        {shown.map(({ value, label }) => (
          <label key={value} className="flex items-center gap-2.5 px-3 py-1.5 text-sm text-gray-700 cursor-pointer hover:bg-gray-50">
            <input
              type="checkbox"
              checked={selected.includes(value)}
              onChange={() => toggle(value)}
              className="w-4 h-4 flex-shrink-0"
            />
            <span className="min-w-0 break-words">{label}</span>
          </label>
        ))}
        {shown.length === 0 && <p className="px-3 py-2 text-sm text-gray-500">Nothing found.</p>}
      </div>
      {selected.length > 0 && (
        <div className="border-t border-gray-100 p-1">
          <button
            type="button"
            onClick={() => onChange([])}
            className="w-full px-2 py-1.5 rounded-md text-left text-sm font-medium text-neu-green hover:bg-gray-50"
          >
            Clear
          </button>
        </div>
      )}
    </div>
  )
}
