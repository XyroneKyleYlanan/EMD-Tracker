import { useState } from 'react'
import api from '../lib/api'
import { NEW_DEPARTMENT } from '../lib/options'
import { useCloseForm } from '../lib/useCloseForm'
import { useEscapeKey } from '../lib/useEscapeKey'
import { useKeepFocus } from '../lib/useKeepFocus'
import { useAuth } from '../contexts/auth'
import { useConfirm } from '../contexts/confirm'
import { useToast } from '../contexts/toast'
import DepartmentSelect from './DepartmentSelect'
import PasswordInput from './PasswordInput'
import Select from './Select'

const ROLES = [
  { value: 'staff', label: 'Staff' },
  { value: 'officer', label: 'Officer' },
  { value: 'admin', label: 'Administrator' },
  { value: 'department', label: 'Department (books venues only)' },
]

const EMPTY = {
  name: '',
  email: '',
  password: '',
  role: 'staff',
  department_id: '',
  is_active: true,
}

// Mount this only while it's open, so every opening starts from the user it was given.
export default function UserFormDialog({ open, user, onClose, onSaved }) {
  const { user: currentUser } = useAuth()
  const toast = useToast()
  const confirm = useConfirm()
  const isSelf = !!user && user.id === currentUser.id
  const [form, setForm] = useState(() => user
    ? {
        name: user.name || '',
        email: user.email || '',
        password: '',
        role: user.role || 'staff',
        department_id: user.department ? String(user.department.id) : '',
        is_active: user.is_active ?? true,
      }
    : EMPTY)
  const [errors, setErrors] = useState({})
  const [submitting, setSubmitting] = useState(false)

  const close = useCloseForm(form, onClose)
  useEscapeKey(close, open)
  const windowRef = useKeepFocus(open)

  if (!open) return null

  function update(field, value) {
    setForm((prev) => ({ ...prev, [field]: value }))
  }

  function question() {
    const details = [form.name, form.email, ROLES.find((role) => role.value === form.role).label]
    if (!user) return { title: 'Add this account?', details, message: 'They can log in right away with the password you typed.', action: 'Add account', danger: false }
    const message = !form.is_active && user.is_active
      ? 'They will no longer be able to log in.'
      : form.password ? `The new password signs ${isSelf ? 'you out on your other devices' : 'them out on all their devices'}.` : null
    return { title: 'Save these changes?', details, message, action: 'Save changes', danger: false }
  }

  async function handleSubmit(e) {
    e.preventDefault()
    if (form.role === 'department' && !form.department_id) {
      setErrors({ department_id: ['Choose the department this account belongs to.'] })
      return
    }
    setErrors({})
    if (!(await confirm(question()))) return
    setSubmitting(true)
    try {
      const payload = {
        name: form.name,
        email: form.email,
        role: form.role,
        department_id: form.role === 'department' && form.department_id ? Number(form.department_id) : null,
      }
      if (user) {
        payload.is_active = form.is_active
        if (form.password) payload.password = form.password
        await api.put(`/users/${user.id}`, payload)
        toast.success('Account updated.')
      } else {
        payload.password = form.password
        await api.post('/users', payload)
        toast.success(`Account for "${form.name}" added.`)
      }
      onSaved()
    } catch (err) {
      setErrors(err.response?.data?.errors || { _: [err.response?.data?.message || 'Failed to save.'] })
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <div className="fixed inset-0 z-50 flex items-start md:items-center justify-center p-4 md:p-6">
      <div className="fixed inset-0 bg-black/40" onClick={close}></div>

      <div ref={windowRef} role="dialog" aria-modal="true" tabIndex={-1} aria-label={user ? 'Edit account' : 'New account'} className="relative bg-white rounded-xl shadow-xl w-full max-w-md max-h-full flex flex-col outline-none">
        <header className="px-6 py-4 border-b border-gray-200">
          <h2 className="text-lg font-semibold text-gray-900">{user ? 'Edit account' : 'New account'}</h2>
        </header>

        <form id="user-form" onSubmit={handleSubmit} className="flex-1 overflow-y-auto px-6 py-5 space-y-4">
          <Field label="Full name" htmlFor="user-name" error={errors.name?.[0]}>
            <input
              id="user-name"
              type="text"
              required
              value={form.name}
              onChange={(e) => update('name', e.target.value)}
              className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-neu-green focus:border-transparent"
            />
          </Field>

          <Field label="Email" htmlFor="user-email" error={errors.email?.[0]}>
            <input
              id="user-email"
              type="email"
              required
              value={form.email}
              onChange={(e) => update('email', e.target.value)}
              className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-neu-green focus:border-transparent"
            />
          </Field>

          <Field
            label={user ? 'New password' : 'Password'}
            htmlFor="user-password"
            optional={!!user}
            error={errors.password?.[0]}
            hint={!user
              ? 'Minimum 8 characters.'
              : isSelf
                ? 'Leave blank to keep your current password. A new one signs you out on your other devices.'
                : 'Leave blank to keep the current password. A new one signs them out on all their devices.'}
          >
            <PasswordInput
              id="user-password"
              required={!user}
              minLength={8}
              value={form.password}
              onChange={(e) => update('password', e.target.value)}
              className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-neu-green focus:border-transparent"
            />
          </Field>

          <Field
            label="Role"
            htmlFor="user-role"
            error={errors.role?.[0]}
            hint={isSelf ? 'You cannot change your own role.' : undefined}
          >
            <Select
              id="user-role"
              value={form.role}
              onChange={(value) => update('role', value)}
              disabled={isSelf}
              options={ROLES}
            />
          </Field>

          {form.role === 'department' && (
            <Field label="Department" htmlFor="user-department" error={errors.department_id?.[0]}>
              <DepartmentSelect id="user-department" value={form.department_id} onChange={(value) => update('department_id', value)} current={user?.department?.id} />
            </Field>
          )}

          {user && (
            <Field
              label="Active"
              error={errors.is_active?.[0]}
              hint={isSelf ? 'You cannot deactivate your own account.' : undefined}
            >
              <label className={`flex items-center gap-2 ${isSelf ? 'cursor-not-allowed opacity-60' : 'cursor-pointer'}`}>
                <input
                  type="checkbox"
                  checked={form.is_active}
                  onChange={(e) => update('is_active', e.target.checked)}
                  disabled={isSelf}
                  className="rounded-md border-gray-300 text-neu-green focus:ring-neu-green"
                />
                <span className="text-sm text-gray-700">
                  {form.is_active ? 'Account is active' : 'Account is deactivated'}
                </span>
              </label>
            </Field>
          )}

          {errors._ && (
            <div className="p-3 bg-rose-50 border border-rose-200 rounded-lg text-sm text-rose-800">
              {errors._[0]}
            </div>
          )}
        </form>

        <footer className="px-6 py-3 border-t border-gray-200 flex items-center justify-end gap-2">
          <button
            type="button"
            onClick={close}
            className="text-sm text-gray-600 hover:bg-gray-100 px-3 py-2 rounded-lg transition"
          >
            Cancel
          </button>
          <button
            type="submit"
            form="user-form"
            disabled={submitting || (form.role === 'department' && form.department_id === NEW_DEPARTMENT)}
            className="text-sm bg-neu-green hover:bg-neu-green-dark text-white px-4 py-2 rounded-lg font-medium transition disabled:opacity-60"
          >
            {submitting ? 'Saving...' : user ? 'Save changes' : 'Add account'}
          </button>
        </footer>
      </div>
    </div>
  )
}

function Field({ label, htmlFor, error, optional, hint, children }) {
  return (
    <div>
      <label htmlFor={htmlFor} className="block text-sm font-medium text-gray-700 mb-1">
        {label} {optional && <span className="text-gray-500 font-normal">(optional)</span>}
      </label>
      {children}
      {hint && !error && <div className="text-xs text-gray-500 mt-1">{hint}</div>}
      {error && <div className="text-xs text-rose-600 mt-1">{error}</div>}
    </div>
  )
}
