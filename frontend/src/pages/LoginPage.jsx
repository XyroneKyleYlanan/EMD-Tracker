import { useState } from 'react'
import { Link, Navigate, useNavigate } from 'react-router-dom'
import { useAuth } from '../contexts/auth'
import { isServerUnreachable } from '../lib/errors'
import { Field } from '../components/Dialog'
import PasswordInput from '../components/PasswordInput'
import SignInCard, { FormError, mainButton, signInInput } from '../components/SignInCard'

export default function LoginPage() {
  const { user, login } = useAuth()
  const navigate = useNavigate()
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [error, setError] = useState(null)
  const [submitting, setSubmitting] = useState(false)

  if (user) {
    return <Navigate to={`/${user.role}`} replace />
  }

  async function handleSubmit(e) {
    e.preventDefault()
    setError(null)
    setSubmitting(true)
    try {
      const u = await login(email, password)
      navigate(`/${u.role}`, { replace: true })
    } catch (err) {
      const msg = isServerUnreachable(err)
        ? "Can't reach the EMD Tracker server. Make sure the app is running, then try again."
        : err.response?.data?.errors?.email?.[0]
          || err.response?.data?.message
          || 'Login failed. Please try again.'
      setError(msg)
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <SignInCard title="Sign in" hint="Use your EMD Tracker account.">
      <form onSubmit={handleSubmit} className="space-y-4">
        <Field label="Email" htmlFor="email">
          <input
            id="email"
            type="email"
            value={email}
            onChange={(e) => setEmail(e.target.value)}
            required
            autoComplete="email"
            className={signInInput}
            placeholder="you@neu.edu.ph"
          />
        </Field>

        <div>
          <Field label="Password" htmlFor="password">
            <PasswordInput
              id="password"
              value={password}
              onChange={(e) => setPassword(e.target.value)}
              required
              autoComplete="current-password"
              placeholder="Your password"
              className={signInInput}
            />
          </Field>
          <div className="mt-1.5 text-right">
            <Link to="/forgot-password" className="text-xs font-medium text-neu-green hover:underline">Forgot password?</Link>
          </div>
        </div>

        <FormError>{error}</FormError>

        <button type="submit" disabled={submitting} className={mainButton}>
          {submitting ? 'Signing in...' : 'Sign in'}
        </button>
      </form>
    </SignInCard>
  )
}
