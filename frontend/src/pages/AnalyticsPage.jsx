import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../lib/api'
import { useAuth } from '../contexts/auth'
import StatCard from '../components/StatCard'
import EventBadges from '../components/EventBadges'
import ReadinessDonut from '../components/ReadinessDonut'
import EventDetailDrawer from '../components/EventDetailDrawer'
import LoadError from '../components/LoadError'
import Select from '../components/Select'
import { ChevronDownIcon } from '../components/icons'
import { MONTHS, WEEKDAYS, busiest, count, duration, percent } from '../lib/analytics'
import { formatDateCompact, formatMonthYear, formatTimeRange } from '../lib/format'

const ALL = 'all'

const STATUSES = [
  { key: 'upcoming', label: 'Upcoming' },
  { key: 'ongoing', label: 'Ongoing' },
  { key: 'completed', label: 'Completed' },
  { key: 'cancelled', label: 'Cancelled' },
]

// Rows a list shows before "Show all".
const SHOWN = 8

// A department by its short name, with the full one on hover.
const byLabel = (department) => ({ ...department, name: department.label, title: department.name })

export default function AnalyticsPage() {
  const { user } = useAuth()
  const [year, setYear] = useState(ALL)
  const [data, setData] = useState(null)
  const [loading, setLoading] = useState(true)
  const [loadError, setLoadError] = useState(null)
  const [selectedId, setSelectedId] = useState(null)
  const [refresh, setRefresh] = useState(0)

  // Show the loading state from the moment the year changes (or the drawer
  // changed something), then fetch.
  function chooseYear(value) {
    setLoading(true)
    setYear(value)
  }

  function reload() {
    setLoading(true)
    setRefresh((n) => n + 1)
  }

  function retry() {
    setLoadError(null)
    reload()
  }

  useEffect(() => {
    // Ignore answers for a year the user has already switched away from.
    let current = true
    api.get('/analytics', { params: year === ALL ? {} : { year } })
      .then((res) => { if (current) { setData(res.data); setLoadError(null) } })
      .catch((err) => { if (current) setLoadError(err) })
      .finally(() => { if (current) setLoading(false) })
    return () => { current = false }
  }, [year, refresh])

  return (
    <div className="max-w-6xl mx-auto">
      <div className="flex items-start justify-between gap-4 mb-6 flex-wrap">
        <div>
          <h1 className="text-2xl md:text-3xl font-semibold text-gray-900">Analytics</h1>
          <p className="text-sm text-gray-500 mt-1">How the university&apos;s venues are used, and how the EMD&apos;s preparation is going.</p>
        </div>

        <Select
          label="Year"
          value={year}
          onChange={chooseYear}
          options={[{ value: ALL, label: 'All years' }, ...[...(data?.years || [])].reverse().map((y) => ({ value: y, label: String(y) }))]}
          minWidth={128}
          className="flex-shrink-0 w-32 px-3.5 py-2.5 border border-gray-300 rounded-lg bg-white hover:bg-gray-50 text-sm font-medium text-gray-900"
        />
      </div>

      {loadError ? (
        <LoadError error={loadError} onRetry={retry} />
      ) : !data ? (
        <div className="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
          {[0, 1, 2, 3].map((i) => (
            <div key={i} className="bg-white rounded-xl border border-gray-200 p-5 h-28 animate-pulse">
              <div className="h-3 bg-gray-200 rounded-md w-2/3 mb-3"></div>
              <div className="h-8 bg-gray-100 rounded-md w-1/3"></div>
            </div>
          ))}
        </div>
      ) : (
        <div className={loading ? 'opacity-60' : ''}>
          <Highlights data={data} />

          <SectionHeading title="Venues and departments" subtitle={`Events per year, not counting cancelled ones.${!data.year && data.years.length > data.columns.length ? ` Total also counts the years before ${data.columns[0]}.` : ''}`} className="mt-10" />
          <section className="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">
            <CountList title="Bookings per venue" subtitle="Click a venue to see which departments booked it." items={data.venues} columns={data.columns} noun="venues" />
            <CountList
              title="Bookings per department"
              subtitle="An event shared by two departments counts for both."
              items={data.departments.list.map(byLabel)}
              columns={data.columns}
              noun="departments"
            >
              <Unlisted departments={data.departments} isAdmin={user.role === 'admin'} />
            </CountList>
          </section>

          <SectionHeading title="Busiest times" subtitle="When venues are the hardest to get." className="mt-10" />
          <section className="grid grid-cols-1 lg:grid-cols-5 gap-6">
            <ColumnChart
              className="lg:col-span-3"
              title="By month"
              subtitle={data.since && (!data.year || data.year === data.years[0]) ? `The schedule starts in ${formatMonthYear(data.since)}.` : `In ${data.year}.`}
              counts={data.months}
              names={MONTHS}
            />
            <ColumnChart className="lg:col-span-2" title="By day of the week" subtitle="The day an event starts." counts={data.weekdays} names={WEEKDAYS} />
          </section>

          <SectionHeading title="Online bookings" subtitle="What departments asked for on the website, and how fast the EMD answered." className="mt-10" />
          <section className="grid grid-cols-2 md:grid-cols-4 gap-4">
            <StatCard label="Requests" value={data.requests.total} accent="slate" />
            <StatCard label="Approved" value={data.requests.approved} sublabel={data.requests.answer_minutes !== null && `of ${data.requests.approved + data.requests.declined} answered`} accent="slate" />
            <StatCard label="On a waitlist" value={data.requests.waitlisted} accent="slate" />
            <StatCard label="Average time to answer" value={duration(data.requests.answer_minutes)} accent="slate" />
          </section>

          <SectionHeading title="Events" subtitle={`Everything on the schedule${data.year ? ` in ${data.year}` : ''}, cancelled events too.`} className="mt-10" />
          <section className="grid grid-cols-2 md:grid-cols-4 gap-4">
            <StatCard label="Total" value={data.schedule.total} accent="slate" />
            <StatCard label="Internal" value={data.schedule.total - data.schedule.external} accent="slate" />
            <StatCard label="External" value={data.schedule.external} accent="slate" />
            <StatCard label="Rescheduled" value={data.schedule.rescheduled} accent="slate" />
            {STATUSES.map((s) => (
              <StatCard key={s.key} label={s.label} value={data.schedule.status[s.key]} accent="slate" />
            ))}
          </section>
          <p className="mt-2 text-xs text-gray-500">
            Internal + External = Total. Upcoming + Ongoing + Completed + Cancelled = Total. Rescheduled events moved to a new date and are already counted in the Total.
          </p>

          <SectionHeading title="EMD preparation" subtitle="Events the EMD prepares, and how ready they are." className="mt-10" />
          <section className="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
            <StatCard label="Prepared events" value={data.stats.totalEvents} accent="blue" />
            <StatCard label="Total tasks" value={data.stats.totalTasks} accent="slate" />
            <StatCard
              label="Tasks done"
              value={data.stats.tasksDone}
              sublabel={`${data.stats.tasksDonePercent}%`}
              accent="green"
            />
            <StatCard label="People with tasks" value={data.stats.activeMembers} accent="amber" />
          </section>

          <section className="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <ReadinessDonut distribution={data.distribution} />

            <div className="bg-white rounded-xl border border-gray-200 p-5">
              <div className="flex items-center justify-between mb-3">
                <h3 className="text-sm font-semibold text-gray-900">
                  Top 5 most urgent events
                </h3>
                <Link to={`/${user.role}/events`} className="text-xs font-medium text-neu-green hover:underline">
                  View all events
                </Link>
              </div>

              {data.topUrgent.length === 0 ? (
                <div className="text-sm text-gray-500 py-8 text-center">
                  No upcoming events.
                </div>
              ) : (
                <div className="space-y-2">
                  {data.topUrgent.map((event) => {
                    const pct = event.task_summary.total > 0
                      ? Math.round((event.task_summary.done / event.task_summary.total) * 100)
                      : 0
                    return (
                      <button
                        key={event.id}
                        onClick={() => setSelectedId(event.id)}
                        className="w-full text-left flex items-center justify-between gap-3 p-3 bg-gray-50 hover:bg-gray-100 rounded-lg transition"
                      >
                        <div className="min-w-0 flex-1">
                          <div className="text-sm font-medium text-gray-900 truncate">{event.name}</div>
                          <div className="text-xs text-gray-500 mt-0.5">
                            {formatDateCompact(event.event_date)}{event.event_time ? ` · ${formatTimeRange(event.event_time)}` : ''} · {event.task_summary.done}/{event.task_summary.total} tasks ({pct}%)
                          </div>
                        </div>
                        <EventBadges event={event} size="sm" showScheduled={false} />
                      </button>
                    )
                  })}
                </div>
              )}
            </div>
          </section>
        </div>
      )}

      <EventDetailDrawer
        key={selectedId}
        eventId={selectedId}
        onClose={() => setSelectedId(null)}
        onChanged={reload}
        canEdit={false}
        canDelete={false}
      />
    </div>
  )
}

function SectionHeading({ title, subtitle, className = '' }) {
  return (
    <div className={`mb-3 ${className}`}>
      <h2 className="text-base font-semibold text-gray-900">{title}</h2>
      <p className="text-xs text-gray-500 mt-0.5">{subtitle}</p>
    </div>
  )
}

// The three answers people open this page for.
function Highlights({ data }) {
  const venue = data.venues[0]
  const department = data.departments.list[0]
  const month = busiest(data.months, MONTHS)
  const day = busiest(data.weekdays, WEEKDAYS)
  const held = data.schedule.total - data.schedule.status.cancelled

  return (
    <section className="grid grid-cols-1 md:grid-cols-3 gap-4">
      <Highlight label="Most used venue" value={venue?.total > 0 && venue.name} note={venue && `${count(venue.total, 'event')}, ${percent(venue.total, held)}% of all`} />
      <Highlight
        label="Books the most"
        value={department?.total > 0 && department.label}
        note={department && `${department.label === department.name ? '' : `${department.name}, `}${count(department.total, 'event')}`}
      />
      <Highlight label="Busiest month" value={month && `${month.name}${data.year ? ` ${data.year}` : ''}`} note={month && `${count(month.events, 'event')}. The busiest day is ${day.name}.`} />
    </section>
  )
}

function Highlight({ label, value, note }) {
  return (
    <div className="bg-white rounded-xl border border-gray-200 p-5">
      <div className="text-sm font-medium text-gray-600">{label}</div>
      <div className="mt-2 text-xl font-semibold text-gray-900 break-words">{value || 'None yet'}</div>
      {value && <div className="mt-1 text-xs text-gray-500">{note}</div>}
    </div>
  )
}

// A name with a number for each year, and the total.
function CountRow({ item, columns, className = 'text-gray-900', chevron }) {
  const several = columns.length > 1
  return (
    <>
      <span className={`flex items-center gap-1.5 min-w-0 text-left ${className}`}>
        <span className="truncate group-hover:underline">{item.name}</span>
        {chevron}
      </span>
      {columns.map((year) => (
        <span key={year} className={several ? 'text-gray-500' : `${className} font-medium`}>
          <span className="sr-only">{year}: </span>{item.years[year] || 0}
        </span>
      ))}
      {several && <span className={`${className} font-medium`}><span className="sr-only">Total: </span>{item.total}</span>}
    </>
  )
}

// A ranking with a bar for the total and a number for each year. A venue opens
// to show its departments.
function CountList({ title, subtitle, items, columns, noun, children }) {
  const [all, setAll] = useState(false)
  const [open, setOpen] = useState(null)
  const most = items[0]?.total || 0
  const several = columns.length > 1
  // The unused ones are last, and only in the full list.
  const top = items.slice(0, SHOWN).filter((item) => item.total > 0)
  const cells = { gridTemplateColumns: `minmax(0, 1fr) repeat(${columns.length + (several ? 1 : 0)}, 2.75rem)` }

  return (
    <div className="bg-white rounded-xl border border-gray-200 p-5">
      <h3 className="text-sm font-semibold text-gray-900">{title}</h3>
      <p className="text-xs text-gray-500 mt-0.5 mb-4">{subtitle}</p>
      {most === 0 ? (
        <div className="text-sm text-gray-500 py-4 text-center">No bookings yet.</div>
      ) : (
        <>
          <div className="grid text-xs text-gray-500 text-right" style={cells} aria-hidden="true">
            <span></span>
            {columns.map((year) => <span key={year}>{year}</span>)}
            {several && <span>Total</span>}
          </div>
          <ul className="mt-2 space-y-3">
            {(all ? items : top).map((item) => (
              <li key={item.title || item.name} title={`${item.title || item.name}: ${count(item.total, 'event')}`}>
                {item.departments?.length > 0 ? (
                  <button
                    type="button"
                    onClick={() => setOpen(open === item.name ? null : item.name)}
                    aria-expanded={open === item.name}
                    className="grid w-full items-baseline text-sm text-right tabular-nums group"
                    style={cells}
                  >
                    <CountRow
                      item={item}
                      columns={columns}
                      chevron={<ChevronDownIcon width={14} height={14} className={`flex-shrink-0 text-gray-400 transition ${open === item.name ? 'rotate-180' : ''}`} />}
                    />
                  </button>
                ) : (
                  <div className="grid items-baseline text-sm text-right tabular-nums" style={cells}>
                    <CountRow item={item} columns={columns} />
                  </div>
                )}
                <div className="mt-1 h-2 rounded-r bg-neu-green" style={{ width: item.total ? `${Math.max(1, (item.total / most) * 100)}%` : 0 }} />
                {open === item.name && item.departments?.length > 0 && (
                  <ul className="mt-2 mb-4 pl-3 space-y-1.5">
                    {item.departments.map(byLabel).map((department) => (
                      <li key={department.title} title={`${department.title}: ${count(department.total, 'event')}`} className="grid items-baseline text-xs text-right tabular-nums" style={cells}>
                        <CountRow item={department} columns={columns} className="text-gray-600" />
                      </li>
                    ))}
                  </ul>
                )}
              </li>
            ))}
          </ul>
          {items.length > top.length && (
            <button type="button" onClick={() => setAll(!all)} aria-expanded={all} className="mt-4 text-xs font-medium text-neu-green hover:underline">
              {all ? 'Show fewer' : `Show all ${items.length} ${noun}`}
            </button>
          )}
        </>
      )}
      {children}
    </div>
  )
}

// Events whose typed department isn't on the list, so nothing is left out quietly.
function Unlisted({ departments: { unlisted, blank }, isAdmin }) {
  const [open, setOpen] = useState(false)
  if (!unlisted.events && !blank) return null

  return (
    <div className="mt-4 pt-4 border-t border-gray-100 text-xs text-gray-500">
      {unlisted.events > 0 && (
        <p>
          {count(unlisted.events, 'event')} {unlisted.events === 1 ? 'names' : 'name'} an office that isn&apos;t on the department list.{' '}
          <button type="button" onClick={() => setOpen(!open)} aria-expanded={open} className="font-medium text-neu-green hover:underline">
            {open ? 'Hide the names' : 'See the names'}
          </button>
        </p>
      )}
      {open && (
        <>
          <div className="mt-3 max-h-56 overflow-y-auto overscroll-contain">
            <ul className="columns-2 gap-6 pr-2 text-gray-700">
              {unlisted.names.map((office) => (
                <li key={office.name} className="flex justify-between gap-2 py-0.5 break-inside-avoid">
                  <span className="min-w-0 break-words">{office.name}</span>
                  <span className="tabular-nums text-gray-500">{office.events}</span>
                </li>
              ))}
            </ul>
          </div>
          {isAdmin && (
            <p className="mt-3">
              Add an office, or another spelling of a department, in{' '}
              <Link to="/admin/departments" className="font-medium text-neu-green hover:underline">Manage departments</Link>.
            </p>
          )}
        </>
      )}
      {blank > 0 && <p className={unlisted.events > 0 ? 'mt-1' : ''}>{count(blank, 'event')} {blank === 1 ? 'has' : 'have'} no department.</p>}
    </div>
  )
}

function ColumnChart({ title, subtitle, counts, names, className = '' }) {
  const most = Math.max(...counts)
  return (
    <div className={`bg-white rounded-xl border border-gray-200 p-5 ${className}`}>
      <h3 className="text-sm font-semibold text-gray-900">{title}</h3>
      <p className="text-xs text-gray-500 mt-0.5 mb-4">{subtitle}</p>
      <ul className="flex items-end gap-1 sm:gap-2">
        {counts.map((events, i) => (
          <li key={names[i]} title={`${names[i]}: ${count(events, 'event')}`} className="flex-1 min-w-0 text-center text-xs">
            <span className="block font-medium text-gray-700 tabular-nums">{events}</span>
            <span className="block mx-auto mt-1 w-full max-w-9 rounded-t bg-neu-green" style={{ height: most ? Math.round((events / most) * 128) : 0 }}></span>
            <span className="block border-t border-gray-200 pt-1.5 text-gray-500"><span className="sr-only">{names[i]}</span><span aria-hidden="true">{names[i].slice(0, 3)}</span></span>
          </li>
        ))}
      </ul>
    </div>
  )
}
