import { useEffect, useState } from 'react'
import api from './api'

/**
 * What already holds a venue while it, the date and the time are being chosen.
 * Pass null when there's nothing to check yet. `checked` says the answer is for
 * what's on screen now, so an old reply can't show up late.
 */
export function useClashes(slot) {
  const query = slot && new URLSearchParams(Object.entries(slot).filter(([, value]) => value !== '' && value != null)).toString()
  const [result, setResult] = useState({ query: null, clashes: [] })

  useEffect(() => {
    if (!query) return
    let current = true
    const timer = setTimeout(() => {
      api.get(`/event-clashes?${query}`)
        .then((res) => { if (current) setResult({ query, clashes: res.data.clashes || [] }) })
        .catch(() => {})
    }, 400)
    return () => { current = false; clearTimeout(timer) }
  }, [query])

  const checked = !!query && result.query === query
  return {
    clashes: checked ? result.clashes : [],
    checked,
    // The server's own answer when someone took the slot just before saving.
    setClashes: (clashes) => setResult({ query, clashes }),
  }
}
