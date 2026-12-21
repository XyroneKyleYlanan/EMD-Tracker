import { useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../lib/api'
import { isServerUnreachable } from '../lib/errors'
import { Field } from '../components/Dialog'
import SignInCard, { FormError, mainButton, signInInput } from '../components/SignInCard'

export default function ForgotPasswordPage() {
  const [email, setEmail] = useState('')
  const [sent, setSent] = useState(null)
  const [error, setError] = useState(null)
  const [sending, setSending] = useState(false)

  async function handleSubmit(e) {
    e.preventDefault()
    setError(null)
    setSending(true)
    try {
      setSent((await api.post('/forgot-password', { email })).data.message)
    } catch (err) {
      setError(isServerUnreachable(err)
        ? "Can't reach the EMD Tracker server. Make sure the app is running, then try again."
        : err.response.data.message || 'Something went wrong. Please try again.')
    } finally {
      setSending(false)
    }
  }

  return (
    <SignInCard title="Forgot password" hint={sent ? 'Check your email.' : 'Enter your email and we\'ll send a link to set a new password.'}>
      {sent ? (
        <p role="status" className="p-3 bg-emerald-50 border border-emerald-200 rounded-lg text-sm text-emerald-900">{sent}</p>
      ) : (
        <form onSubmit={handleSubmit} className="space-y-4">
          <Field label="Email" htmlFor="email">
            <input id="email" type="email" required autoFocus autoComplete="email" value={email} onChange={(e) => setEmail(e.target.value)} placeholder="you@neu.edu.ph" className={signInInput} />
          </Field>
          <FormError>{error}</FormError>
          <button type="submit" disabled={sending} className={mainButton}>{sending ? 'Sending...' : 'Send link'}</button>
        </form>
      )}
      <p className="mt-5 text-center">
        <Link to="/login" className="text-sm font-medium text-neu-green hover:underline">Back to login</Link>
      </p>
    </SignInCard>
  )
}
