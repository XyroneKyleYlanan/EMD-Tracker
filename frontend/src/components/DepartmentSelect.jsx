import { useEffect, useState } from 'react'
import api from '../lib/api'
import { NEW_DEPARTMENT } from '../lib/options'
import { inputClass } from './Dialog'
import Select from './Select'


/**
 * Chooses a department from the list. A missing one can be added right here,
 * so nobody has to leave the form. `extra` are options of the form's own. The
 * form can't be saved while the value is NEW_DEPARTMENT.
 */
export default function DepartmentSelect({ id, value, onChange, current, extra = [], placeholder = 'Choose a department…' }) {
  const [departments, setDepartments] = useState([])
  const adding = value === NEW_DEPARTMENT
  const [name, setName] = useState('')
  const [error, setError] = useState(null)

  useEffect(() => {
    api.get('/departments').then((res) => setDepartments(res.data.departments)).catch(() => {})
  }, [])

  async function add() {
    setError(null)
    try {
      const { department } = (await api.post('/departments', { name: name.trim() })).data
      setDepartments((prev) => [...prev, department].sort((a, b) => a.name.localeCompare(b.name)))
      onChange(String(department.id))
      setName('')
    } catch (err) {
      setError(err.response?.data?.errors?.name?.[0] || 'Could not add the department.')
    }
  }

  return (
    <>
      <Select
        id={id}
        value={value}
        onChange={onChange}
        placeholder={placeholder}
        options={[
          ...extra,
          ...departments
            .filter((d) => d.is_active || d.id === current)
            .map((d) => ({ value: String(d.id), label: d.short_name ? `${d.name} (${d.short_name})` : d.name })),
          { value: NEW_DEPARTMENT, label: '+ Add a new department…' },
        ]}
      />
      {adding && (
        <div className="mt-2 p-3 bg-gray-50 border border-gray-200 rounded-lg space-y-2">
          <input
            type="text"
            value={name}
            onChange={(e) => setName(e.target.value)}
            onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); if (name.trim()) add() } }}
            placeholder="e.g. College of Music"
            aria-label="New department name"
            autoFocus
            className={`${inputClass} bg-white`}
          />
          {error && <div className="text-xs text-rose-600">{error}</div>}
          <button type="button" onClick={add} disabled={!name.trim()} className="text-sm bg-white border border-gray-300 hover:bg-gray-100 px-3 py-1.5 rounded-lg font-medium disabled:opacity-50">
            Add department
          </button>
        </div>
      )}
    </>
  )
}
