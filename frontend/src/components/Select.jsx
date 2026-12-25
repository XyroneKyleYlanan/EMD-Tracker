import { useEffect, useId, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { useDropdown } from '../lib/useDropdown'
import { CheckIcon, ChevronDownIcon } from './icons'

const LONG_LIST = 12
const FIELD = 'w-full px-3 py-2 border border-gray-300 rounded-lg bg-white text-base md:text-sm text-gray-900'

/**
 * The app's one dropdown, used instead of the browser's so it looks the same
 * everywhere. `options` are { value, label, group? }; options with the same
 * group sit under that heading. Long lists get a search box.
 */
export default function Select({ id, value, onChange, options, label, disabled = false, placeholder = 'Choose…', className = FIELD, minWidth = 0 }) {
  const { open, place, show, close, buttonRef, panelRef } = useDropdown({ minWidth, modal: true })
  const selected = options.find((option) => option.value === value)

  return (
    <>
      <button
        ref={buttonRef}
        id={id}
        type="button"
        disabled={disabled}
        onClick={() => (open ? close() : show())}
        onKeyDown={(e) => { if (!open && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) { e.preventDefault(); show() } }}
        aria-haspopup="listbox"
        aria-expanded={open}
        aria-label={label && `${label}: ${selected?.label ?? placeholder}`}
        className={`inline-flex items-center justify-between gap-2 text-left transition focus:outline-none focus-visible:ring-2 focus-visible:ring-neu-green disabled:bg-gray-100 disabled:text-gray-500 disabled:cursor-not-allowed ${className}`}
      >
        <span className={`truncate ${selected ? '' : 'text-gray-500'}`}>{selected?.label ?? placeholder}</span>
        <ChevronDownIcon width={14} height={14} className="flex-shrink-0 opacity-60" />
      </button>

      {open && createPortal(
        // Clicks stay here: React would otherwise pass them on to the row or window around the button.
        <div onClick={(e) => e.stopPropagation()}>
          <div className="fixed inset-0 z-[60]" onClick={() => close()}></div>
          <OptionList
            panelRef={panelRef}
            place={place}
            options={options}
            value={value}
            onChoose={(next) => { close(true); if (next !== value) onChange(next) }}
            onLeave={() => close(true)}
          />
        </div>,
        document.body
      )}
    </>
  )
}

function OptionList({ panelRef, place, options, value, onChoose, onLeave }) {
  const listId = useId()
  const [query, setQuery] = useState('')
  const [active, setActive] = useState(() => Math.max(0, options.findIndex((option) => option.value === value)))
  const listRef = useRef(null)
  const searchRef = useRef(null)
  const typed = useRef({ text: '', at: 0 })
  const long = options.length > LONG_LIST
  const wanted = query.trim().toLowerCase()
  const shown = wanted ? options.filter((option) => `${option.label} ${option.group || ''}`.toLowerCase().includes(wanted)) : options

  useEffect(() => {
    (searchRef.current || listRef.current)?.focus({ preventScroll: true })
  }, [])

  useEffect(() => {
    listRef.current?.querySelector('[data-active]')?.scrollIntoView({ block: 'nearest' })
  }, [active, query])

  function handleKeyDown(e) {
    const move = { ArrowDown: active + 1, ArrowUp: active - 1, Home: 0, End: shown.length - 1 }[e.key]
    if (move !== undefined && !(long && (e.key === 'Home' || e.key === 'End'))) {
      e.preventDefault()
      setActive(Math.max(0, Math.min(shown.length - 1, move)))
    } else if (e.key === 'Enter' || (e.key === ' ' && !long)) {
      e.preventDefault()
      if (shown[active]) onChoose(shown[active].value)
    } else if (e.key === 'Tab') {
      e.preventDefault()
      onLeave()
    } else if (!long && e.key.length === 1 && !e.metaKey && !e.ctrlKey) {
      // Typing jumps to the option that starts with those letters, like the browser's own.
      const now = Date.now()
      typed.current = { text: (now - typed.current.at > 700 ? '' : typed.current.text) + e.key.toLowerCase(), at: now }
      const match = shown.findIndex((option) => option.label.toLowerCase().startsWith(typed.current.text))
      if (match >= 0) setActive(match)
    }
  }

  return (
    <div ref={panelRef} onKeyDown={handleKeyDown} style={place} className="fixed z-[60] flex flex-col bg-white border border-gray-200 rounded-lg shadow-lg">
      {long && (
        <div className="p-2 border-b border-gray-100">
          <input
            ref={searchRef}
            type="search"
            value={query}
            onChange={(e) => { setQuery(e.target.value); setActive(0) }}
            placeholder="Search"
            aria-label="Search the choices"
            aria-controls={listId}
            className="w-full px-2.5 py-1.5 border border-gray-300 rounded-md text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-neu-green focus:border-transparent"
          />
        </div>
      )}
      <div
        ref={listRef}
        id={listId}
        role="listbox"
        aria-label="Choices"
        tabIndex={-1}
        aria-activedescendant={shown[active] ? `${listId}-${active}` : undefined}
        className="overflow-y-auto overscroll-contain max-h-72 py-1 focus:outline-none"
      >
        {shown.map((option, i) => (
          <div key={option.value}>
            {option.group && option.group !== shown[i - 1]?.group && (
              <div className="px-3 pt-2.5 pb-1 text-xs font-semibold text-gray-500">{option.group}</div>
            )}
            <div
              id={`${listId}-${i}`}
              role="option"
              aria-selected={option.value === value}
              data-active={i === active ? '' : undefined}
              onMouseMove={() => i !== active && setActive(i)}
              onClick={() => onChoose(option.value)}
              className={`flex items-center justify-between gap-3 px-3 py-2 text-sm cursor-pointer ${i === active ? 'bg-gray-50' : ''} ${option.value === value ? 'font-medium text-gray-900' : 'text-gray-700'}`}
            >
              <span className="min-w-0 break-words">{option.label}</span>
              {option.value === value && <CheckIcon width={14} height={14} className="flex-shrink-0 text-neu-green" />}
            </div>
          </div>
        ))}
        {shown.length === 0 && <p className="px-3 py-2 text-sm text-gray-500">Nothing found.</p>}
      </div>
    </div>
  )
}
