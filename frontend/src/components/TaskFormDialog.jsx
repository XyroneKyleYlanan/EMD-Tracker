import { useEffect, useState } from 'react'
import api from '../lib/api'
import { formatDateCompact } from '../lib/format'
import { ROLE_LABELS } from '../lib/roles'
import { useCloseForm } from '../lib/useCloseForm'
import { useEscapeKey } from '../lib/useEscapeKey'
import { useKeepFocus } from '../lib/useKeepFocus'
import DatePicker from './DatePicker'
import Select from './Select'

const PRIORITIES = [
  { value: 'low', label: 'Low' },
  { value: 'medium', label: 'Medium' },
  { value: 'high', label: 'High' },
]

const STATUSES = [
  { value: 'pending', label: 'Pending' },
  { value: 'in_progress', label: 'In progress' },
  { value: 'done', label: 'Done' },
]

const EMPTY = {
  name: '',
  description: '',
  due_date: '',
  status: 'pending',
  priority: 'medium',
  assigned_to: '',
}

// Mount this only while it's open, so every opening starts from the task it was given.
export default function TaskFormDialog({ open, eventId, eventLastDay, task, onClose, onSaved }) {
  const [form, setForm] = useState(() => task
    ? {
        name: task.name || '',
        description: task.description || '',
        due_date: task.due_date ? task.due_date.slice(0, 10) : '',
        status: task.status || 'pending',
        priority: task.priority || 'medium',
        assigned_to: task.assigned_to ? String(task.assigned_to) : '',
      }
    : EMPTY)
  const [staff, setStaff] = useState([])
  const [errors, setErrors] = useState({})
  const [submitting, setSubmitting] = useState(false)

  useEffect(() => {
    if (!open) return
    api.get('/users').then((res) => {
      // Anyone in the office can take a task, whatever their role.
      setStaff(res.data.users || [])
    })
  }, [open])

  const close = useCloseForm(form, onClose)
  useEscapeKey(close, open)
  const windowRef = useKeepFocus(open)

  if (!open) return null

  // Active staff, plus the current assignee even if they were deactivated since.
  const staffOptions = staff.filter((u) => u.role !== 'department' && (u.is_active || u.id === task?.assigned_to))

  function update(field, value) {
    setForm((prev) => ({ ...prev, [field]: value }))
  }

  async function handleSubmit(e) {
    e.preventDefault()
    if (!form.due_date) {
      setErrors({ due_date: ['Choose a due date.'] })
      return
    }
    setErrors({})
    setSubmitting(true)
    try {
      const payload = {
        name: form.name,
        description: form.description || null,
        due_date: form.due_date,
        status: form.status,
        priority: form.priority,
        assigned_to: form.assigned_to === '' ? null : Number(form.assigned_to),
      }
      const res = task
        ? await api.put(`/tasks/${task.id}`, payload)
        : await api.post(`/events/${eventId}/tasks`, payload)
      onSaved(res.data.task)
    } catch (err) {
      setErrors(err.response?.data?.errors || { _: [err.response?.data?.message || 'Failed to save.'] })
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <div className="fixed inset-0 z-50 flex items-start md:items-center justify-center p-4 md:p-6">
      <div className="fixed inset-0 bg-black/40" onClick={close}></div>

      <div ref={windowRef} role="dialog" aria-modal="true" tabIndex={-1} aria-label={task ? 'Edit task' : 'New task'} className="relative bg-white rounded-xl shadow-xl w-full max-w-md max-h-full flex flex-col outline-none">
        <header className="px-6 py-4 border-b border-gray-200">
          <h2 className="text-lg font-semibold text-gray-900">{task ? 'Edit task' : 'New task'}</h2>
        </header>

        <form onSubmit={handleSubmit} className="flex-1 overflow-y-auto px-6 py-5 space-y-4">
          <Field label="Task name" htmlFor="task-name" error={errors.name?.[0]}>
            <input
              id="task-name"
              type="text"
              required
              value={form.name}
              onChange={(e) => update('name', e.target.value)}
              className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-neu-green focus:border-transparent"
            />
          </Field>

          <Field label="Description" htmlFor="task-description" optional error={errors.description?.[0]}>
            <textarea
              id="task-description"
              rows={2}
              maxLength={2000}
              value={form.description}
              onChange={(e) => update('description', e.target.value)}
              className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-neu-green focus:border-transparent"
            />
          </Field>

          <Field label="Due date" htmlFor="task-due" error={errors.due_date?.[0]}>
            <DatePicker id="task-due" label="Due date" value={form.due_date} onChange={(day) => update('due_date', day)} />
            {/* Allowed (some work comes after an event), but often a typo. */}
            {eventLastDay && form.due_date > eventLastDay && (
              <div className="text-xs text-amber-700 mt-1">
                This is after the event ends ({formatDateCompact(eventLastDay)}). Tasks lock once the event is over, so only the administrator could update this one.
              </div>
            )}
          </Field>

          <div className="grid grid-cols-2 gap-3">
            <Field label="Priority" htmlFor="task-priority" error={errors.priority?.[0]}>
              <Select id="task-priority" value={form.priority} onChange={(value) => update('priority', value)} options={PRIORITIES} />
            </Field>
            <Field label="Status" htmlFor="task-status" error={errors.status?.[0]}>
              <Select id="task-status" value={form.status} onChange={(value) => update('status', value)} options={STATUSES} />
            </Field>
          </div>

          <Field label="Assigned to" htmlFor="task-assignee" optional error={errors.assigned_to?.[0]}>
            <Select
              id="task-assignee"
              value={form.assigned_to}
              onChange={(value) => update('assigned_to', value)}
              options={[
                { value: '', label: 'Unassigned' },
                ...staffOptions.map((u) => ({
                  value: String(u.id),
                  label: `${u.name}${u.role === 'staff' ? '' : ` (${ROLE_LABELS[u.role]})`}${u.is_active ? '' : ' (deactivated)'}`,
                })),
              ]}
            />
          </Field>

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
            onClick={handleSubmit}
            disabled={submitting}
            className="text-sm bg-neu-green hover:bg-neu-green-dark text-white px-4 py-2 rounded-lg font-medium transition disabled:opacity-60"
          >
            {submitting ? 'Saving...' : task ? 'Save changes' : 'Add task'}
          </button>
        </footer>
      </div>
    </div>
  )
}

function Field({ label, htmlFor, error, optional, children }) {
  return (
    <div>
      <label htmlFor={htmlFor} className="block text-sm font-medium text-gray-700 mb-1">
        {label} {optional && <span className="text-gray-500 font-normal">(optional)</span>}
      </label>
      {children}
      {error && <div className="text-xs text-rose-600 mt-1">{error}</div>}
    </div>
  )
}
