import { useEffect } from 'react'
import { createPortal } from 'react-dom'
import { useNavigate } from 'react-router-dom'
import { useDropdown } from '../lib/useDropdown'
import { ChevronDownIcon } from './icons'

/**
 * A button that opens a short menu, like Export. Each item is
 * { label, hint?, onClick } or, for another page, { label, hint?, to }.
 */
export default function MenuButton({ label, items, note, disabled = false }) {
  const { open, place, show, close, buttonRef, panelRef } = useDropdown({ minWidth: 240 })
  const navigate = useNavigate()

  useEffect(() => {
    if (open) panelRef.current?.querySelector('[role=menuitem]')?.focus({ preventScroll: true })
  }, [open, panelRef])

  function choose(item) {
    close()
    if (item.to) navigate(item.to)
    else item.onClick()
  }

  function handleKeyDown(e) {
    const step = { ArrowDown: 1, ArrowUp: -1 }[e.key]
    if (!step) return
    e.preventDefault()
    const all = [...panelRef.current.querySelectorAll('[role=menuitem]')]
    all[(all.indexOf(document.activeElement) + step + all.length) % all.length].focus()
  }

  return (
    <>
      <button
        ref={buttonRef}
        type="button"
        onClick={() => (open ? close() : show())}
        disabled={disabled}
        aria-haspopup="menu"
        aria-expanded={open}
        className="inline-flex items-center gap-1.5 border border-gray-300 bg-white hover:bg-gray-50 text-gray-700 text-sm font-medium px-4 py-2 rounded-lg transition disabled:opacity-50 disabled:cursor-not-allowed"
      >
        {label}
        <ChevronDownIcon width={14} height={14} className="text-gray-500" />
      </button>
      {open && createPortal(
        <div ref={panelRef} role="menu" aria-label={label} onKeyDown={handleKeyDown} style={place} className="fixed z-30 bg-white border border-gray-200 rounded-lg shadow-lg py-1">
          {items.map((item) => (
            <button key={item.label} type="button" role="menuitem" onClick={() => choose(item)} className="block w-full text-left px-3 py-2 hover:bg-gray-50 focus:bg-gray-50 focus:outline-none">
              <span className="block text-sm font-medium text-gray-900">{item.label}</span>
              {item.hint && <span className="block text-xs text-gray-500">{item.hint}</span>}
            </button>
          ))}
          {note && <p className="border-t border-gray-100 mt-1 px-3 pt-2 pb-1 text-xs text-gray-500">{note}</p>}
        </div>,
        document.body
      )}
    </>
  )
}
