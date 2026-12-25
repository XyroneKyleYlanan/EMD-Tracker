import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import './index.css'
import App from './App.jsx'

// A page left open during an update asks for files that are gone. Reloading gets the new ones, once.
window.addEventListener('vite:preloadError', (event) => {
  if (Date.now() - Number(sessionStorage.getItem('reloaded_at')) < 10000) return
  event.preventDefault()
  sessionStorage.setItem('reloaded_at', Date.now())
  window.location.reload()
})

createRoot(document.getElementById('root')).render(
  <StrictMode>
    <App />
  </StrictMode>,
)
