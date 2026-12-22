import { useEffect, useState } from 'react'
import api from '../lib/api'
import { AuthContext } from './auth'

export function AuthProvider({ children }) {
  const [user, setUser] = useState(() => {
    const stored = localStorage.getItem('emd_user')
    return stored ? JSON.parse(stored) : null
  })
  // With a saved session, check it with the server before showing pages.
  const [loading, setLoading] = useState(() => !!localStorage.getItem('emd_token'))

  useEffect(() => {
    if (!localStorage.getItem('emd_token')) return

    api.get('/me')
      .then((res) => {
        setUser(res.data.user)
        localStorage.setItem('emd_user', JSON.stringify(res.data.user))
      })
      .catch((err) => {
        // Only drop the session if the server rejected it, not when it's unreachable or has a problem.
        if (err.response?.status === 401) forget()
      })
      .finally(() => setLoading(false))
  }, [])

  async function login(email, password) {
    const res = await api.post('/login', { email, password })
    localStorage.setItem('emd_token', res.data.token)
    localStorage.setItem('emd_user', JSON.stringify(res.data.user))
    setUser(res.data.user)
    return res.data.user
  }

  // This browser no longer knows who was signed in.
  function forget() {
    localStorage.removeItem('emd_token')
    localStorage.removeItem('emd_user')
    setUser(null)
  }

  async function logout() {
    try {
      await api.post('/logout')
    } catch {
      // ignore — token may already be invalid
    }
    forget()
  }

  return (
    <AuthContext.Provider value={{ user, loading, login, logout, forget }}>
      {children}
    </AuthContext.Provider>
  )
}
