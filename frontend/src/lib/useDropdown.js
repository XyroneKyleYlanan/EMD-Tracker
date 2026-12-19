import { useCallback, useEffect, useRef, useState } from 'react'
import { useEscapeKey } from './useEscapeKey'

const GAP = 4
const EDGE = 8
// Opens upward when there's less room than this below and more above.
const ROOM = 240

/**
 * Opens a panel right under a button (or above it near the bottom of the
 * screen). It's placed on the page itself, so tables and windows can't cut it
 * off. It closes with Escape, or when the page moves. With `modal`, the panel
 * brings its own cover that catches clicks outside.
 */
export function useDropdown({ minWidth = 0, modal = false } = {}) {
  const [place, setPlace] = useState(null)
  const buttonRef = useRef(null)
  const panelRef = useRef(null)
  const open = place !== null

  const close = useCallback((returnFocus = false) => {
    setPlace(null)
    if (returnFocus) buttonRef.current?.focus()
  }, [])

  function show() {
    const box = buttonRef.current.getBoundingClientRect()
    const width = Math.max(box.width, minWidth)
    const below = window.innerHeight - box.bottom - GAP - EDGE
    const above = box.top - GAP - EDGE
    setPlace({
      left: Math.max(EDGE, Math.min(box.left, window.innerWidth - width - EDGE)),
      width,
      ...(below < ROOM && above > below
        ? { bottom: window.innerHeight - box.top + GAP, maxHeight: above }
        : { top: box.bottom + GAP, maxHeight: below }),
    })
  }

  useEscapeKey(() => close(true), open)

  useEffect(() => {
    if (!open) return
    const closeOutside = (e) => {
      if (!panelRef.current?.contains(e.target) && !buttonRef.current?.contains(e.target)) close()
    }
    const closeNow = () => close()
    if (!modal) document.addEventListener('mousedown', closeOutside)
    window.addEventListener('scroll', closeOutside, true)
    window.addEventListener('resize', closeNow)
    return () => {
      document.removeEventListener('mousedown', closeOutside)
      window.removeEventListener('scroll', closeOutside, true)
      window.removeEventListener('resize', closeNow)
    }
  }, [open, modal, close])

  return { open, place, show, close, buttonRef, panelRef }
}
