import { useEffect, useState } from 'react'
import api from '../lib/api'
import { useAuth } from '../contexts/auth'
import LoadError from '../components/LoadError'
import StatCard from '../components/StatCard'
import Tabs from '../components/Tabs'
import TaskRow from '../components/TaskRow'

const FILTERS = [
  { value: 'open', label: 'Open' },
  { value: 'all', label: 'All' },
  { value: 'pending', label: 'Pending' },
  { value: 'in_progress', label: 'In progress' },
  { value: 'done', label: 'Done' },
]

export default function StaffTasksPage() {
  const { user } = useAuth()
  const [data, setData] = useState(null)
  const [loading, setLoading] = useState(true)
  const [loadError, setLoadError] = useState(null)
  const [filter, setFilter] = useState('open')

  function loadTasks() {
    api.get('/my-tasks')
      .then((res) => { setData(res.data); setLoadError(null) })
      .catch(setLoadError)
      .finally(() => setLoading(false))
  }

  function fetchTasks() {
    setLoading(true)
    loadTasks()
  }

  useEffect(() => {
    loadTasks()
  }, [])

  if (loadError && !loading) {
    return (
      <div className="max-w-4xl mx-auto">
        <LoadError error={loadError} onRetry={fetchTasks} />
      </div>
    )
  }

  if (loading || !data) {
    return (
      <div className="max-w-4xl mx-auto">
        <div className="h-8 bg-gray-200 rounded-md w-1/3 animate-pulse mb-6"></div>
        <div className="space-y-3">
          {[0, 1, 2].map((i) => (
            <div key={i} className="bg-white rounded-xl border border-gray-200 p-5 h-16 animate-pulse"></div>
          ))}
        </div>
      </div>
    )
  }

  // Tasks on a cancelled event are on hold: only "All" lists them, matching the counts above.
  const active = data.tasks.filter((t) => t.event?.status !== 'cancelled')
  const filtered = filter === 'all'
    ? data.tasks
    : filter === 'open'
      ? active.filter((t) => t.status !== 'done')
      : active.filter((t) => t.status === filter)

  return (
    <div className="max-w-4xl mx-auto">
      <div className="mb-6">
        <h1 className="text-2xl md:text-3xl font-semibold text-gray-900">My tasks</h1>
        <p className="text-sm text-gray-500 mt-1">Everything assigned to you across all events.</p>
      </div>

      <section className="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <StatCard label="Total" value={data.summary.total} accent="slate" />
        <StatCard label="Pending" value={data.summary.pending} accent="slate" />
        <StatCard label="In progress" value={data.summary.in_progress} accent="amber" />
        <StatCard label="Done" value={data.summary.done} accent="green" />
      </section>

      <Tabs label="Show" tabs={FILTERS} value={filter} onChange={setFilter} className="mb-4" />

      {filtered.length === 0 ? (
        <div className="bg-white rounded-xl border border-gray-200 border-dashed p-10 text-center text-sm text-gray-500">
          {filter === 'all' ? 'No tasks assigned to you yet.' : `No ${filter.replace('_', ' ')} tasks.`}
        </div>
      ) : (
        <div className="space-y-2">
          {filtered.map((task) => (
            <TaskRow
              key={task.id}
              task={task}
              currentUser={user}
              showEvent
              onChanged={fetchTasks}
            />
          ))}
        </div>
      )}
    </div>
  )
}
