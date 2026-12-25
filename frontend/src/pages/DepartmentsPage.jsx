import { useEffect, useState } from 'react'
import api from '../lib/api'
import { useConfirm } from '../contexts/confirm'
import { useToast } from '../contexts/toast'
import Dialog, { Field, inputClass } from '../components/Dialog'
import LoadError from '../components/LoadError'
import ManageTabs from '../components/ManageTabs'
import RowButton from '../components/RowButton'
import Select from '../components/Select'

const count = (n, word) => `${n} ${word}${n === 1 ? '' : 's'}`

// Admin-only: the departments that events and accounts belong to.
export default function DepartmentsPage() {
  const toast = useToast()
  const confirm = useConfirm()
  const [departments, setDepartments] = useState(null)
  const [loadError, setLoadError] = useState(null)
  const [dialog, setDialog] = useState(null) // { type: 'edit' | 'merge', item? }

  function fetchDepartments() {
    api.get('/departments')
      .then((res) => { setDepartments(res.data.departments); setLoadError(null) })
      .catch(setLoadError)
  }

  useEffect(() => {
    fetchDepartments()
  }, [])

  function saved(message) {
    setDialog(null)
    toast.success(message)
    fetchDepartments()
  }

  async function toggleHidden(department) {
    try {
      await api.put(`/departments/${department.id}`, { is_active: !department.is_active })
      saved(department.is_active ? `${department.name} is hidden from the list.` : `${department.name} is back on the list.`)
    } catch {
      toast.error('Failed to update the department.')
    }
  }

  async function remove(department) {
    if (!(await confirm({ title: `Delete ${department.name}?`, action: 'Delete' }))) return
    try {
      await api.delete(`/departments/${department.id}`)
      saved(`${department.name} deleted.`)
    } catch (err) {
      toast.error(err.response?.data?.message || 'Failed to delete the department.')
    }
  }

  return (
    <div className="max-w-4xl mx-auto">
      <ManageTabs />
      <div className="flex items-start justify-between gap-4 mb-6 flex-wrap">
        <div className="max-w-xl">
          <h1 className="text-2xl md:text-3xl font-semibold text-gray-900">Departments</h1>
          <p className="text-sm text-gray-500 mt-1">
            Events and department accounts choose from this list. Merge duplicates, and hide the ones no longer used.
          </p>
        </div>
        <button onClick={() => setDialog({ type: 'edit' })} className="text-sm bg-neu-green hover:bg-neu-green-dark text-white px-4 py-2 rounded-lg font-medium transition">
          + Add department
        </button>
      </div>

      {loadError ? (
        <LoadError error={loadError} onRetry={() => { setLoadError(null); fetchDepartments() }} />
      ) : !departments ? (
        <div className="h-64 bg-white rounded-xl border border-gray-200 animate-pulse" />
      ) : departments.length === 0 ? (
        <div className="bg-white rounded-xl border border-gray-200 border-dashed p-10 text-center text-sm text-gray-500">No departments yet.</div>
      ) : (
        <ul className="bg-white rounded-xl border border-gray-200 divide-y divide-gray-100">
          {departments.map((d) => {
            const used = d.events_count > 0 || d.users_count > 0
            return (
              <li key={d.id} className="flex items-center justify-between gap-3 px-4 py-2.5">
                <div className={`min-w-0 ${d.is_active ? '' : 'opacity-60'}`}>
                  <div className="text-sm font-medium text-gray-900 sm:truncate">
                    {d.name}
                    {d.short_name && <span className="ml-2 font-normal text-gray-500">{d.short_name}</span>}
                  </div>
                  <div className="text-xs text-gray-500">
                    {d.is_active ? '' : 'Hidden · '}{count(d.events_count, 'event')} · {count(d.users_count, 'account')}
                  </div>
                </div>
                <div className="flex items-center gap-1 flex-shrink-0">
                  <RowButton onClick={() => setDialog({ type: 'edit', item: d })}>Edit</RowButton>
                  <RowButton onClick={() => setDialog({ type: 'merge', item: d })}>Merge</RowButton>
                  {used || !d.is_active
                    ? <RowButton onClick={() => toggleHidden(d)}>{d.is_active ? 'Hide' : 'Show'}</RowButton>
                    : <RowButton danger onClick={() => remove(d)}>Delete</RowButton>}
                </div>
              </li>
            )
          })}
        </ul>
      )}

      {dialog?.type === 'edit' && <DepartmentDialog department={dialog.item} onClose={() => setDialog(null)} onSaved={saved} />}
      {dialog?.type === 'merge' && <MergeDialog department={dialog.item} departments={departments} onClose={() => setDialog(null)} onSaved={saved} />}
    </div>
  )
}

function DepartmentDialog({ department, onClose, onSaved }) {
  const [name, setName] = useState(department?.name || '')
  const [shortName, setShortName] = useState(department?.short_name || '')
  const [otherNames, setOtherNames] = useState(department?.other_names || '')
  const [errors, setErrors] = useState({})

  async function submit(e) {
    e.preventDefault()
    const payload = { name, short_name: shortName.trim() || null, other_names: otherNames.trim() || null }
    try {
      if (department) await api.put(`/departments/${department.id}`, payload)
      else await api.post('/departments', payload)
      onSaved(department ? 'Department updated.' : `${name} added.`)
    } catch (err) {
      setErrors(err.response?.data?.errors || { _: [err.response?.data?.message || 'Failed to save the department.'] })
    }
  }

  return (
    <Dialog title={department ? 'Edit department' : 'New department'} onClose={onClose} onSubmit={submit} submitLabel={department ? 'Save changes' : 'Add department'} error={errors._?.[0]}>
      <Field label="Name" htmlFor="department-name" error={errors.name?.[0]}>
        <input id="department-name" type="text" required value={name} onChange={(e) => setName(e.target.value)} className={inputClass} placeholder="e.g. College of Nursing" />
      </Field>
      <Field label="Short name" htmlFor="department-short" error={errors.short_name?.[0]} hint="Shown on the Schedule. Leave it blank to show the full name.">
        <input id="department-short" type="text" maxLength={50} value={shortName} onChange={(e) => setShortName(e.target.value)} className={inputClass} placeholder="e.g. CON" />
      </Field>
      <Field label="Also written as" htmlFor="department-other" error={errors.other_names?.[0]} hint="Other ways it's typed on the Schedule, with a comma between them. Analytics counts them all together.">
        <input id="department-other" type="text" maxLength={1000} value={otherNames} onChange={(e) => setOtherNames(e.target.value)} className={inputClass} placeholder="e.g. Nursing Dept, BSN" />
      </Field>
    </Dialog>
  )
}

function MergeDialog({ department, departments, onClose, onSaved }) {
  const others = departments.filter((d) => d.id !== department.id)
  const confirm = useConfirm()
  const [intoId, setIntoId] = useState('')
  const [error, setError] = useState(null)
  const target = others.find((d) => String(d.id) === intoId)

  async function submit(e) {
    e.preventDefault()
    if (!(await confirm({ title: `Merge ${department.name} into ${target.name}?`, message: 'This can\'t be undone.', action: 'Merge' }))) return
    try {
      const res = await api.post(`/departments/${department.id}/merge`, { into_id: Number(intoId) })
      onSaved(res.data.message)
    } catch (err) {
      setError(err.response?.data?.message || 'Failed to merge.')
    }
  }

  return (
    <Dialog title={`Merge ${department.name}`} onClose={onClose} onSubmit={submit} submitLabel="Merge" submitDisabled={!intoId}>
      <Field label="Merge into" htmlFor="merge-into" error={error}>
        <Select id="merge-into" value={intoId} onChange={setIntoId} placeholder="Choose a department…" options={others.map((d) => ({ value: String(d.id), label: d.name }))} />
      </Field>
      {target && (
        <p className="text-sm text-gray-700 p-3 bg-amber-50 border border-amber-200 rounded-lg">
          {count(department.events_count, 'event')} and {count(department.users_count, 'account')} will move to {target.name}, and {department.name} will be removed.
        </p>
      )}
    </Dialog>
  )
}
