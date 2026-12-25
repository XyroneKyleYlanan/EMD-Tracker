import { useEffect } from 'react'

// The name on the browser's tab: "Schedule · EMD Tracker".
export function usePageTitle(title) {
  useEffect(() => {
    document.title = title ? `${title} · EMD Tracker` : 'EMD Tracker'
  }, [title])
}
