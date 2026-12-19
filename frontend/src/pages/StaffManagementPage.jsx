import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../lib/api'
import { useAuth } from '../contexts/auth'
import { useConfirm } from '../contexts/confirm'
import { useToast } from '../contexts/toast'
import LoadError from '../components/LoadError'
import UserFormDialog from '../components/UserFormDialog'
import { ROLE_COLORS, ROLE_LABELS } from '../lib/roles'

export default function StaffManagementPage() {
  const { user: currentUser } = useAuth()
  const toast = useToast()
  const confirm = useConfirm()

  const [users, setUsers] = useState([])
  const [loading, setLoading] = useState(true)
  const [loadError, setLoadError] = useState(null)
  const [roleFilter, setRoleFilter] = useState('all')
  const [statusFilter, setStatusFilter] = useState('active')
  const [formOpen, setFormOpen] = useState(false)
  const [editingUser, setEditingUser] = useState(null)

  function loadUsers() {
    api.get('/users')
      .then((res) => { setUsers(res.data.users || []); setLoadError(null) })
      .catch(setLoadError)
      .finally(() => setLoading(false))
  }

  function fetchUsers() {
    setLoading(true)
    loadUsers()
  }

  useEffect(() => {
    loadUsers()
  }, [])

  const filtered = users.filter((u) => {
    if (roleFilter !== 'all' && u.role !== roleFilter) return false
    if (statusFilter === 'active' && !u.is_active) return false
    if (statusFilter === 'inactive' && u.is_active) return false
    return true
  })

  function handleNew() {
    setEditingUser(null)
    setFormOpen(true)
  }

  function handleEdit(u) {
    setEditingUser(u)
    setFormOpen(true)
  }

  async function handleDeactivate(u) {
    if (u.id === currentUser.id) {
      toast.error('You cannot deactivate your own account.')
      return
    }
    if (!(await confirm({ title: `Deactivate ${u.name}?`, message: 'They will no longer be able to log in.', action: 'Deactivate' }))) return
    try {
      await api.delete(`/users/${u.id}`)
      toast.success(`${u.name} deactivated.`)
      fetchUsers()
    } catch (err) {
      toast.error(err.response?.data?.message || 'Failed to deactivate user.')
    }
  }

  async function handleReactivate(u) {
    try {
      await api.put(`/users/${u.id}`, { is_active: true })
      toast.success(`${u.name} reactivated.`)
      fetchUsers()
    } catch {
      toast.error('Failed to reactivate user.')
    }
  }

  function handleSaved() {
    setFormOpen(false)
    setEditingUser(null)
    fetchUsers()
  }

  // The role counts are for active accounts, to match the Active list the page opens on.
  // Deactivated accounts are counted on their own, so the numbers never look missing.
  const activeUsers = users.filter((u) => u.is_active)
  const counts = {
    total: users.length,
    active: activeUsers.length,
    deactivated: users.length - activeUsers.length,
    admin: activeUsers.filter((u) => u.role === 'admin').length,
    officer: activeUsers.filter((u) => u.role === 'officer').length,
    staff: activeUsers.filter((u) => u.role === 'staff').length,
    department: activeUsers.filter((u) => u.role === 'department').length,
  }

  return (
    <div className="max-w-6xl mx-auto">
      <div className="flex items-start justify-between gap-4 mb-6 flex-wrap">
        <div>
          <h1 className="text-2xl md:text-3xl font-semibold text-gray-900">Accounts</h1>
          <p className="text-sm text-gray-500 mt-1">
            {loadError
              ? 'Accounts for everyone who uses EMD Tracker.'
              : loading && users.length === 0
                ? ' ' // keeps the line's height until the counts are known
                : `${counts.deactivated ? `${counts.active} active` : `${counts.total} total`} · ${counts.admin} admin${counts.admin === 1 ? '' : 's'} · ${counts.officer} officer${counts.officer === 1 ? '' : 's'} · ${counts.staff} staff${counts.department ? ` · ${counts.department} department${counts.department === 1 ? '' : 's'}` : ''}${counts.deactivated ? ` · ${counts.deactivated} deactivated` : ''}`}
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <Link
            to="/admin/departments"
            className="border border-gray-300 bg-white hover:bg-gray-50 text-gray-700 text-sm font-medium px-4 py-2 rounded-lg transition"
          >
            Manage departments
          </Link>
          <button
            onClick={handleNew}
            className="bg-neu-green hover:bg-neu-green-dark text-white text-sm font-medium px-4 py-2 rounded-lg transition flex-shrink-0"
          >
            + Add account
          </button>
        </div>
      </div>

      <div className="flex flex-wrap items-center gap-2 mb-4">
        <div className="flex items-center gap-1 bg-white border border-gray-200 rounded-lg p-1">
          <FilterBtn active={roleFilter === 'all'} onClick={() => setRoleFilter('all')} label="All roles" />
          <FilterBtn active={roleFilter === 'admin'} onClick={() => setRoleFilter('admin')} label="Admin" />
          <FilterBtn active={roleFilter === 'officer'} onClick={() => setRoleFilter('officer')} label="Officer" />
          <FilterBtn active={roleFilter === 'staff'} onClick={() => setRoleFilter('staff')} label="Staff" />
          <FilterBtn active={roleFilter === 'department'} onClick={() => setRoleFilter('department')} label="Department" />
        </div>

        <div className="flex items-center gap-1 bg-white border border-gray-200 rounded-lg p-1">
          <FilterBtn active={statusFilter === 'active'} onClick={() => setStatusFilter('active')} label="Active" />
          <FilterBtn active={statusFilter === 'inactive'} onClick={() => setStatusFilter('inactive')} label="Deactivated" />
          <FilterBtn active={statusFilter === 'all'} onClick={() => setStatusFilter('all')} label="All" />
        </div>
      </div>

      {loading ? (
        <div className="space-y-2">
          {[0, 1, 2, 3, 4].map((i) => (
            <div key={i} className="bg-white rounded-xl border border-gray-200 p-4 h-16 animate-pulse"></div>
          ))}
        </div>
      ) : loadError ? (
        <LoadError error={loadError} onRetry={fetchUsers} />
      ) : filtered.length === 0 ? (
        <div className="bg-white rounded-xl border border-gray-200 border-dashed p-10 text-center text-sm text-gray-500">
          No accounts match these filters.
        </div>
      ) : (
        <div className="bg-white rounded-xl border border-gray-200 overflow-hidden">
          <div className="hidden md:grid grid-cols-[minmax(0,2fr)_minmax(0,2fr)_140px_120px_180px] gap-4 px-5 py-3 bg-gray-50 text-xs font-semibold text-gray-600 border-b border-gray-200">
            <div>Name</div>
            <div>Email</div>
            <div>Role</div>
            <div>Status</div>
            <div></div>
          </div>

          {filtered.map((u) => (
            <div
              key={u.id}
              className="grid grid-cols-1 md:grid-cols-[minmax(0,2fr)_minmax(0,2fr)_140px_120px_180px] gap-2 md:gap-4 px-5 py-4 border-b border-gray-100 last:border-0 items-center"
            >
              <div className="font-medium text-gray-900 flex items-center gap-2">
                {u.name}
                {u.id === currentUser.id && (
                  <span className="text-[11px] font-medium bg-blue-100 text-blue-700 px-1.5 py-0.5 rounded-md">You</span>
                )}
              </div>
              <div className="min-w-0 text-sm text-gray-600 truncate">{u.email}</div>
              <div>
                <span className={`inline-block text-xs font-medium px-2 py-0.5 rounded-md ${ROLE_COLORS[u.role]}`}>
                  {ROLE_LABELS[u.role]}
                </span>
                {u.department && <div className="text-xs text-gray-500 mt-0.5 truncate" title={u.department.name}>{u.department.short_name || u.department.name}</div>}
              </div>
              <div className="text-xs">
                {u.is_active ? (
                  <span className="inline-flex items-center gap-1.5 text-emerald-700">
                    <span className="w-1.5 h-1.5 bg-emerald-500 rounded-full"></span>
                    Active
                  </span>
                ) : (
                  <span className="inline-flex items-center gap-1.5 text-gray-500">
                    <span className="w-1.5 h-1.5 bg-gray-400 rounded-full"></span>
                    Deactivated
                  </span>
                )}
              </div>
              <div className="flex items-center gap-1 justify-end">
                <button
                  onClick={() => handleEdit(u)}
                  className="text-sm text-gray-600 hover:bg-gray-100 px-2.5 py-1 rounded-md"
                >
                  Edit
                </button>
                {u.id !== currentUser.id && (
                  u.is_active ? (
                    <button
                      onClick={() => handleDeactivate(u)}
                      className="text-sm text-rose-600 hover:bg-rose-50 px-2.5 py-1 rounded-md"
                    >
                      Deactivate
                    </button>
                  ) : (
                    <button
                      onClick={() => handleReactivate(u)}
                      className="text-sm text-emerald-700 hover:bg-emerald-50 px-2.5 py-1 rounded-md"
                    >
                      Reactivate
                    </button>
                  )
                )}
              </div>
            </div>
          ))}
        </div>
      )}

      {formOpen && (
        <UserFormDialog
          key={editingUser?.id ?? 'new'}
          open
          user={editingUser}
          onClose={() => { setFormOpen(false); setEditingUser(null); }}
          onSaved={handleSaved}
        />
      )}
    </div>
  )
}

function FilterBtn({ active, onClick, label }) {
  return (
    <button
      onClick={onClick}
      className={`px-3 py-1 rounded-md text-sm font-medium transition ${
        active ? 'bg-neu-green text-white' : 'text-gray-600 hover:bg-gray-100'
      }`}
    >
      {label}
    </button>
  )
}
