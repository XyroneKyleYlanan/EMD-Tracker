import { useState } from 'react'
import { Link, useLocation } from 'react-router-dom'
import api from '../lib/api'
import { useAuth } from '../contexts/auth'
import { isServerUnreachable } from '../lib/errors'
import { Field } from '../components/Dialog'
import PasswordInput from '../components/PasswordInput'
import SignInCard, { FormError, mainButton, signInInput } from '../components/SignInCard'

// Opened from the link in the email: /reset-password#token=...&email=...
export default function ResetPasswordPage() {
  const { forget } = useAuth()
  const link = new URLSearchParams(useLocation().hash.slice(1))
  const email = link.get('email')
  const token = link.get('token')
  const [password, setPassword] = useState('')
  const [again, setAgain] = useState('')
  const [errors, setErrors] = useState({})
  const [expired, setExpired] = useState(!email || !token)
  const [done, setDone] = useState(false)
  const [saving, setSaving] = useState(false)

  async function handleSubmit(e) {
    e.preventDefault()
    if (password !== again) {
      setErrors({ again: 'The two passwords don\'t match.' })
      return
    }
    setErrors({})
    setSaving(true)
    try {
      await api.post('/reset-password', { email, token, password, password_confirmation: again })
      // Every device was signed out, this one included.
      forget()
      setDone(true)
    } catch (err) {
      const data = err.response?.data
      if (isServerUnreachable(err)) setErrors({ _: "Can't reach the EMD Tracker server. Make sure the app is running, then try again." })
      else if (data.errors?.password) setErrors({ password: data.errors.password[0] })
      else if (err.response.status === 422) setExpired(true)
      else setErrors({ _: data.message || 'Something went wrong. Please try again.' })
    } finally {
      setSaving(false)
    }
  }

  if (done) {
    return (
      <SignInCard title="Password changed" hint="You were signed out on every device.">
        <Link to="/login" className={mainButton}>Log in with your new password</Link>
      </SignInCard>
    )
  }

  if (expired) {
    return (
      <SignInCard title="This link doesn't work anymore" hint="It has expired or was already used.">
        <Link to="/forgot-password" className={mainButton}>Ask for a new link</Link>
      </SignInCard>
    )
  }

  return (
    <SignInCard title="Set a new password" hint={`For ${email}`}>
      <form onSubmit={handleSubmit} className="space-y-4">
        {/* Lets the browser save the new password under the right account. */}
        <input type="email" autoComplete="username" value={email} readOnly hidden />
        <Field label="New password" htmlFor="password" error={errors.password} hint="At least 8 characters.">
          <PasswordInput id="password" required autoFocus minLength={8} autoComplete="new-password" value={password} onChange={(e) => setPassword(e.target.value)} className={signInInput} />
        </Field>
        <Field label="Type it again" htmlFor="password-again" error={errors.again}>
          <PasswordInput id="password-again" required autoComplete="new-password" value={again} onChange={(e) => setAgain(e.target.value)} className={signInInput} />
        </Field>
        <FormError>{errors._}</FormError>
        <button type="submit" disabled={saving} className={mainButton}>{saving ? 'Saving...' : 'Save password'}</button>
      </form>
    </SignInCard>
  )
}
