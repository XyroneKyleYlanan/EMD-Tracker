import { useEffect, useRef } from 'react'

const REACHABLE = 'a[href], button, input, select, textarea, [tabindex]'

/**
 * For an open window: the keyboard starts in it, Tab never leaves it for the
 * page behind, and closing it goes back to where the person was.
 * Put the ref on the window, with tabIndex={-1}.
 */
export function useKeepFocus(active = true) {
  const ref = useRef(null)

  useEffect(() => {
    const panel = ref.current
    if (!active || !panel) return
    const before = document.activeElement
    if (!panel.contains(before)) panel.focus({ preventScroll: true })

    function handleKeyDown(e) {
      if (e.key !== 'Tab') return
      const items = [...panel.querySelectorAll(REACHABLE)].filter((el) => !el.disabled && el.tabIndex >= 0 && el.getClientRects().length > 0)
      const now = document.activeElement
      if (now === (e.shiftKey ? items[0] : items.at(-1)) || (e.shiftKey && now === panel)) {
        e.preventDefault()
        ;(e.shiftKey ? items.at(-1) : items[0])?.focus()
      }
    }
    panel.addEventListener('keydown', handleKeyDown)
    return () => {
      panel.removeEventListener('keydown', handleKeyDown)
      before?.focus?.({ preventScroll: true })
    }
  }, [active])

  return ref
}
