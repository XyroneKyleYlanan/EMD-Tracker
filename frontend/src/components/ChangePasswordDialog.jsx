import { useState } from 'react'
import api from '../lib/api'
import { useEscapeKey } from '../lib/useEscapeKey'
import { useKeepFocus } from '../lib/useKeepFocus'
import { useConfirm } from '../contexts/confirm'
import { useToast } from '../contexts/toast'
import PasswordInput from './PasswordInput'

// Mount this only while it's open, so every opening starts with empty fields.
export default function ChangePasswordDialog({ open, onClose }) {
  const toast = useToast()
  const confirm = useConfirm()
  const [currentPassword, setCurrentPassword] = useState('')
  const [newPassword, setNewPassword] = useState('')
  const [again, setAgain] = useState('')
  const [errors, setErrors] = useState({})
  const [submitting, setSubmitting] = useState(false)

  useEscapeKey(onClose, open)
  const windowRef = useKeepFocus(open)

  if (!open) return null

  async function handleSubmit(e) {
    e.preventDefault()
    setErrors({})

    if (newPassword !== again) {
      setErrors({ new_password: ['Passwords do not match.'] })
      return
    }

    if (!(await confirm({ title: 'Change your password?', message: 'You\'ll be signed out on your other devices.', action: 'Change password', danger: false }))) return
    setSubmitting(true)
    try {
      const res = await api.post('/change-password', {
        current_password: currentPassword,
        new_password: newPassword,
        new_password_confirmation: again,
      })
      toast.success(res.data.message || 'Password changed.')
      onClose()
    } catch (err) {
      setErrors(err.response?.data?.errors || { _: [err.response?.data?.message || 'Failed to change password.'] })
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <div className="fixed inset-0 z-50 flex items-start md:items-center justify-center p-4 md:p-6">
      <div className="fixed inset-0 bg-black/40" onClick={onClose}></div>

      <div ref={windowRef} role="dialog" aria-modal="true" tabIndex={-1} aria-label="Change password" className="relative bg-white rounded-xl shadow-xl w-full max-w-md outline-none">
        <div className="px-6 py-4 border-b border-gray-200">
          <h2 className="text-lg font-semibold text-gray-900">Change password</h2>
          <p className="text-xs text-gray-500 mt-0.5">Use a strong password you don't reuse elsewhere.</p>
        </div>

        <form onSubmit={handleSubmit} className="px-6 py-5 space-y-4">
          <Field label="Current password" htmlFor="current-password" error={errors.current_password?.[0]}>
            <PasswordInput
              id="current-password"
              required
              value={currentPassword}
              onChange={(e) => setCurrentPassword(e.target.value)}
              className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-neu-green focus:border-transparent"
              autoFocus
            />
          </Field>

          <Field
            label="New password"
            htmlFor="new-password"
            error={errors.new_password?.[0]}
            hint="Minimum 8 characters. Your other devices will be signed out."
          >
            <PasswordInput
              id="new-password"
              required
              minLength={8}
              value={newPassword}
              onChange={(e) => setNewPassword(e.target.value)}
              className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-neu-green focus:border-transparent"
            />
          </Field>

          <Field label="Confirm new password" htmlFor="confirm-password" error={errors.new_password_confirmation?.[0]}>
            <PasswordInput
              id="confirm-password"
              required
              minLength={8}
              value={again}
              onChange={(e) => setAgain(e.target.value)}
              className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-neu-green focus:border-transparent"
            />
          </Field>

          {errors._ && (
            <div className="p-3 bg-rose-50 border border-rose-200 rounded-lg text-sm text-rose-800">
              {errors._[0]}
            </div>
          )}

          <div className="flex items-center justify-end gap-2 pt-2">
            <button
              type="button"
              onClick={onClose}
              className="text-sm text-gray-600 hover:bg-gray-100 px-3 py-2 rounded-lg transition"
            >
              Cancel
            </button>
            <button
              type="submit"
              disabled={submitting}
              className="text-sm bg-neu-green hover:bg-neu-green-dark text-white px-4 py-2 rounded-lg font-medium transition disabled:opacity-60"
            >
              {submitting ? 'Changing...' : 'Change password'}
            </button>
          </div>
        </form>
      </div>
    </div>
  )
}

function Field({ label, htmlFor, error, hint, children }) {
  return (
    <div>
      <label htmlFor={htmlFor} className="block text-sm font-medium text-gray-700 mb-1">{label}</label>
      {children}
      {hint && !error && <div className="text-xs text-gray-500 mt-1">{hint}</div>}
      {error && <div className="text-xs text-rose-600 mt-1">{error}</div>}
    </div>
  )
}
