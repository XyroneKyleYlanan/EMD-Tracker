import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../lib/api'
import { downloadFile } from '../lib/download'
import { useAuth } from '../contexts/auth'
import { useToast } from '../contexts/toast'
import EventDetailDrawer from '../components/EventDetailDrawer'
import EventFormDialog from '../components/EventFormDialog'
import ColumnFilter from '../components/ColumnFilter'
import EventBadges, { RescheduledNote } from '../components/EventBadges'
import FilterDialog from '../components/FilterDialog'
import LoadError from '../components/LoadError'
import ReadinessBadge from '../components/ReadinessBadge'
import { ChevronDownIcon, FilterIcon, SearchIcon } from '../components/icons'
import { formatDateRange, formatDayMonth, formatMonthYear, formatTimeRange } from '../lib/format'
import { COLUMNS, choicesFor, matchesFilters, monthFor } from '../lib/scheduleFilters'

const OTHER_COLOR = '#E5E7EB'
// The office's schedule sheet: every NEU event of a year, colored by
// building. Everyone can view it; only the admin adds and edits events.
export default function SchedulePage() {
  const { user } = useAuth()
  const toast = useToast()
  const isAdmin = user.role === 'admin'
  const canExport = isAdmin || user.role === 'officer'

  const [year, setYear] = useState(new Date().getFullYear())
  const [data, setData] = useState(null)
  const [loading, setLoading] = useState(true)
  const [loadError, setLoadError] = useState(null)
  const [search, setSearch] = useState('')
  // Ticked choices per column, e.g. { venue: ['PSB MPH'] }.
  const [filters, setFilters] = useState({})
  const [filtersOpen, setFiltersOpen] = useState(false)
  const [selectedId, setSelectedId] = useState(null)
  const [formOpen, setFormOpen] = useState(false)
  const [editingEvent, setEditingEvent] = useState(null)

  // Only the latest request may update the page, so switching years quickly
  // can't leave one year's events showing as another's.
  const latestRequest = useRef(0)
  function loadSchedule() {
    const request = ++latestRequest.current
    api.get('/schedule', { params: { year } })
      .then((res) => { if (request === latestRequest.current) { setData(res.data); setLoadError(null) } })
      .catch((err) => { if (request === latestRequest.current) setLoadError(err) })
      .finally(() => { if (request === latestRequest.current) setLoading(false) })
  }

  function fetchSchedule() {
    setLoading(true)
    loadSchedule()
  }

  function chooseYear(value) {
    if (value === year) return
    setLoading(true)
    setYear(value)
  }

  useEffect(() => {
    loadSchedule()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [year])

  // The file has exactly the rows on screen, so a filtered page sends their ids.
  async function handleExport(format) {
    const params = new URLSearchParams({ year: shownYear, format })
    if (filtered) params.set('ids', rows.map((row) => row.id).join(','))
    try {
      await downloadFile(`/schedule/export?${params}`, `emd-schedule-${shownYear}.${format}`)
    } catch {
      toast.error('Failed to export the schedule.')
    }
  }

  function handleEdit(event) {
    setSelectedId(null)
    setEditingEvent(event)
    setFormOpen(true)
  }

  async function handleDelete(event) {
    if (!window.confirm(`Delete event "${event.name}"? This cannot be undone.`)) return
    try {
      await api.delete(`/events/${event.id}`)
      toast.success(`Event "${event.name}" deleted.`)
      setSelectedId(null)
      fetchSchedule()
    } catch {
      toast.error('Failed to delete event.')
    }
  }

  function handleSaved(saved) {
    const wasEditing = !!editingEvent
    setFormOpen(false)
    setEditingEvent(null)
    fetchSchedule()
    toast.success(wasEditing ? 'Event updated.' : `Event "${saved?.name || ''}" added to the schedule.`)
  }

  const years = [...(data?.years || [year])].reverse()
  const allRows = data?.events || []
  const query = search.trim().toLowerCase()
  const shownYear = data?.year ?? year
  const rows = allRows.filter((e) =>
    matchesFilters(e, filters) &&
    (!query || [e.name, e.event_type, e.department, e.location, e.control_number, e.remarks, e.clashes?.length ? 'overlap' : null]
      .some((v) => v && v.toLowerCase().includes(query)))
  )
  const filterCount = COLUMNS.filter(({ key }) => filters[key]?.length).length
  const filtered = filterCount > 0 || !!query
  const months = []
  for (const row of rows) {
    const month = monthFor(row, filters)
    let group = months.find((m) => m.month === month)
    if (!group) {
      group = { month, label: formatMonthYear(`${shownYear}-${month.padStart(2, '0')}-01`), rows: [] }
      months.push(group)
    }
    group.rows.push(row)
  }

  function setColumn(key, values) {
    setFilters((prev) => ({ ...prev, [key]: values }))
  }

  function clearAll() {
    setFilters({})
    setSearch('')
  }

  return (
    <div className="max-w-7xl mx-auto">
      <div className="flex items-start justify-between gap-4 mb-5 flex-wrap">
        <div>
          <h1 className="text-2xl md:text-3xl font-semibold text-gray-900">Schedule</h1>
          <p className="text-sm text-gray-500 mt-1">
            Every NEU event and venue booking{!isAdmin && ' · View only'}
          </p>
        </div>
        {canExport && (
          <div className="flex flex-wrap items-center gap-2">
            <ExportMenu onExport={handleExport} shown={filtered ? rows.length : null} disabled={rows.length === 0} />
            {isAdmin && (
              <Link
                to="/admin/venues"
                className="border border-gray-300 bg-white hover:bg-gray-50 text-gray-700 text-sm font-medium px-4 py-2 rounded-lg transition"
              >
                Manage venues
              </Link>
            )}
            {isAdmin && (
              <button
                onClick={() => { setEditingEvent(null); setFormOpen(true) }}
                className="bg-neu-green hover:bg-neu-green-dark text-white text-sm font-medium px-4 py-2 rounded-lg transition"
              >
                + Add event
              </button>
            )}
          </div>
        )}
      </div>

      <div className="flex items-center gap-2 mb-4">
        <div className="relative flex-shrink-0">
          <select
            value={year}
            onChange={(e) => chooseYear(Number(e.target.value))}
            aria-label="Year"
            className="appearance-none pl-3.5 pr-9 py-2.5 border border-gray-300 rounded-lg bg-white text-sm font-medium text-gray-900 cursor-pointer focus:outline-none focus:ring-2 focus:ring-neu-green focus:border-transparent"
          >
            {years.map((y) => <option key={y} value={y}>{y}</option>)}
          </select>
          <ChevronDownIcon width={14} height={14} className="absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none text-gray-500" />
        </div>

        <div className="relative flex-1 min-w-0 md:max-w-sm">
          <SearchIcon width={16} height={16} className="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none" />
          <input
            type="search"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Search"
            aria-label="Search the schedule"
            className="w-full pl-9 pr-3 py-2.5 border border-gray-300 rounded-lg bg-white text-sm focus:outline-none focus:ring-2 focus:ring-neu-green focus:border-transparent"
          />
        </div>

        {/* Phones show cards, which have no column headers to filter from. */}
        <button
          type="button"
          onClick={() => setFiltersOpen(true)}
          aria-label={filterCount ? `Filters, ${filterCount} in use` : 'Filters'}
          className={`md:hidden flex-shrink-0 p-2.5 border rounded-lg bg-white transition ${filterCount ? 'border-neu-green text-neu-green' : 'border-gray-300 text-gray-500'}`}
        >
          <FilterIcon width={19} height={19} fill={filterCount ? 'currentColor' : 'none'} />
        </button>
      </div>

      {loadError ? (
        <LoadError error={loadError} onRetry={() => { setLoadError(null); fetchSchedule() }} />
      ) : loading && !data ? (
        <div className="bg-white rounded-xl border border-gray-200 p-10 animate-pulse">
          <div className="h-6 bg-gray-200 rounded-md w-1/4 mb-4"></div>
          <div className="h-64 bg-gray-100 rounded-md"></div>
        </div>
      ) : allRows.length === 0 ? (
        <div className="bg-white rounded-xl border border-gray-200 border-dashed p-10 text-center text-sm text-gray-500">
          No events scheduled for {shownYear}.
        </div>
      ) : (
        <div className={loading ? 'opacity-60' : ''}>
          {/* Phones get cards so the event name is visible without sideways scrolling. */}
          <div className="md:hidden space-y-5">
            {filtered && <ShownCount shown={rows.length} total={allRows.length} onClear={clearAll} />}
            {months.map((month) => (
              <MonthCards key={month.month} month={month} onOpen={setSelectedId} />
            ))}
          </div>

          <div className="hidden md:block bg-white rounded-xl border border-gray-300 overflow-x-auto">
            <table className="w-full min-w-[1080px] table-fixed text-[13px] border-collapse">
              <colgroup>
                <col className="w-32" />
                <col className="w-36" />
                <col />
                <col className="w-24" />
                <col className="w-32" />
                <col className="w-36" />
                <col className="w-28" />
                <col className="w-36" />
              </colgroup>
              <thead className="text-gray-700">
                <tr>
                  <th colSpan={8} className="relative border-b border-gray-300 px-3 py-2 text-center text-lg font-semibold text-gray-900">
                    {shownYear}
                    {filtered && (
                      <span className="absolute inset-y-0 right-3 flex items-center">
                        <ShownCount shown={rows.length} total={allRows.length} onClear={clearAll} />
                      </span>
                    )}
                  </th>
                </tr>
                <tr className="bg-gray-50 text-[11px]">
                  {COLUMNS.map((column) => (
                    <th key={column.key} className="border border-gray-300 p-0">
                      <ColumnFilter
                        label={column.label}
                        choices={choicesFor(column, allRows, filters[column.key])}
                        selected={filters[column.key] || []}
                        onChange={(values) => setColumn(column.key, values)}
                      />
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {months.map((month) => (
                  <MonthRows key={month.month} month={month} onOpen={setSelectedId} />
                ))}
                {rows.length === 0 && (
                  <tr><td colSpan={8} className="p-10 text-center text-sm text-gray-500">No events match.</td></tr>
                )}
              </tbody>
            </table>
          </div>
        </div>
      )}

      <EventDetailDrawer
        key={selectedId}
        eventId={selectedId}
        onClose={() => setSelectedId(null)}
        onEdit={handleEdit}
        onDelete={handleDelete}
        onChanged={fetchSchedule}
        canEdit={isAdmin}
        canDelete={isAdmin}
      />

      {filtersOpen && (
        <FilterDialog
          rows={allRows}
          filters={filters}
          onChange={setColumn}
          onClear={() => setFilters({})}
          onClose={() => setFiltersOpen(false)}
          shown={rows.length}
        />
      )}

      {formOpen && (
        <EventFormDialog
          event={editingEvent}
          onClose={() => { setFormOpen(false); setEditingEvent(null) }}
          onSaved={handleSaved}
        />
      )}
    </div>
  )
}

// "34 of 373 events · Clear", while the schedule is narrowed.
function ShownCount({ shown, total, onClear }) {
  return (
    <span className="text-xs font-normal text-gray-500">
      {shown} of {total} events
      <button type="button" onClick={onClear} className="ml-2 font-medium text-neu-green hover:underline">Clear</button>
    </span>
  )
}

function MonthRows({ month, onOpen }) {
  return (
    <>
      <tr>
        <td colSpan={8} className="border border-gray-300 px-2.5 py-1.5 bg-gray-100 text-xs font-semibold text-gray-700">
          {month.label} · {month.rows.length} event{month.rows.length === 1 ? '' : 's'}
        </td>
      </tr>
      {month.rows.map((row) => (
        <tr
          key={row.id}
          onClick={() => onOpen(row.id)}
          title="Open event details"
          className="text-gray-900 cursor-pointer hover:brightness-95"
          style={{ backgroundColor: row.building?.color || OTHER_COLOR }}
        >
          <Td className="font-semibold">{formatDateRange(row.event_date, row.end_date, formatDayMonth)}</Td>
          <Td className="whitespace-nowrap">{formatTimeRange(row.event_time, row.end_time) || <Muted>TBA</Muted>}</Td>
          <Td><EventName row={row} /></Td>
          <Td><EventType type={row.event_type} /></Td>
          <Td>{row.department}</Td>
          <Td>{row.location || <Muted>TBA</Muted>}</Td>
          <Td className="break-words">{row.control_number}</Td>
          <Td><Remarks text={row.remarks} /></Td>
        </tr>
      ))}
    </>
  )
}

// Name plus its status badges, the same badges used everywhere else in the app.
function EventName({ row }) {
  return (
    <span className="flex items-start justify-between gap-2">
      <span className="min-w-0">
        <span className={row.status === 'cancelled' ? 'line-through decoration-gray-700' : ''}>{row.name}</span>
        <RescheduledNote event={row} className="text-gray-800" />
      </span>
      <span className="flex-shrink-0 pt-px inline-flex flex-wrap justify-end gap-1">
        <EventBadges event={row} size="sm" showScheduled={false} showCompleted={false} />
        {/* Another upcoming booking at the same venue and time; the event panel has the details. */}
        {row.clashes?.length > 0 && (
          <span title={`Overlaps with ${row.clashes.join(', ')}`} className="inline-flex">
            <ReadinessBadge readiness="overlap" size="sm" />
          </span>
        )}
      </span>
    </span>
  )
}

// Every row says its type with a pill; outside bookings are orange so they can be spotted at a glance.
function EventType({ type }) {
  return <ReadinessBadge readiness={type === 'external' ? 'external' : 'internal'} size="sm" />
}

// Long notes stop at two lines so one row can't stretch the table; the full
// text shows on hover and in the event panel.
function Remarks({ text }) {
  return text ? <span title={text} className="line-clamp-2 break-words">{text}</span> : null
}

// The Export menu's width in pixels (w-60).
const MENU_WIDTH = 240

// "Export" with a choice of file: Excel keeps the building colors, CSV is plain
// text that opens in any app. `shown` is the row count when a filter is in use.
function ExportMenu({ onExport, shown, disabled }) {
  const [open, setOpen] = useState(false)
  const [alignRight, setAlignRight] = useState(false)
  const menuRef = useRef(null)

  // The menu opens to the right of the button, unless that would run off the screen
  // (for Officers, Export is the last button on the right).
  function toggle(e) {
    const { left } = e.currentTarget.getBoundingClientRect()
    setAlignRight(left + MENU_WIDTH > window.innerWidth - 8)
    setOpen((o) => !o)
  }

  useEffect(() => {
    if (!open) return
    const closeOutside = (e) => { if (!menuRef.current?.contains(e.target)) setOpen(false) }
    const closeOnEscape = (e) => { if (e.key === 'Escape') setOpen(false) }
    document.addEventListener('mousedown', closeOutside)
    document.addEventListener('keydown', closeOnEscape)
    return () => {
      document.removeEventListener('mousedown', closeOutside)
      document.removeEventListener('keydown', closeOnEscape)
    }
  }, [open])

  function choose(format) {
    setOpen(false)
    onExport(format)
  }

  return (
    <div ref={menuRef} className="relative">
      <button
        onClick={toggle}
        disabled={disabled}
        aria-haspopup="menu"
        aria-expanded={open}
        className="inline-flex items-center gap-1.5 border border-gray-300 bg-white hover:bg-gray-50 text-gray-700 text-sm font-medium px-4 py-2 rounded-lg transition disabled:opacity-50 disabled:cursor-not-allowed"
      >
        Export
        <ChevronDownIcon width={14} height={14} className="text-gray-500" />
      </button>
      {open && (
        <div role="menu" className={`absolute ${alignRight ? 'right-0' : 'left-0'} mt-1 w-60 bg-white border border-gray-200 rounded-lg shadow-lg py-1 z-20`}>
          <ExportOption label="Excel (.xlsx)" hint="With the building colors" onClick={() => choose('xlsx')} />
          <ExportOption label="CSV (.csv)" hint="Plain text, opens in any app" onClick={() => choose('csv')} />
          {shown !== null && (
            <p className="border-t border-gray-100 mt-1 px-3 pt-2 pb-1 text-xs text-gray-500">
              Only the {shown} event{shown === 1 ? '' : 's'} shown
            </p>
          )}
        </div>
      )}
    </div>
  )
}

function ExportOption({ label, hint, onClick }) {
  return (
    <button role="menuitem" onClick={onClick} className="block w-full text-left px-3 py-2 hover:bg-gray-50 focus:bg-gray-50 focus:outline-none">
      <span className="block text-sm font-medium text-gray-900">{label}</span>
      <span className="block text-xs text-gray-500">{hint}</span>
    </button>
  )
}

// Small notes on a building-colored row stay gray-800 so they're readable on every color.
function Muted({ children }) {
  return <span className="text-gray-800 italic">{children}</span>
}

function MonthCards({ month, onOpen }) {
  return (
    <section>
      <h2 className="text-sm font-semibold text-gray-900 mb-2">
        {month.label} · {month.rows.length} event{month.rows.length === 1 ? '' : 's'}
      </h2>
      <div className="space-y-2">
        {month.rows.map((row) => {
          return (
            <button
              key={row.id}
              type="button"
              onClick={() => onOpen(row.id)}
              className="block w-full text-left rounded-lg border border-black/10 px-3 py-2.5 text-sm text-gray-900"
              style={{ backgroundColor: row.building?.color || OTHER_COLOR }}
            >
              <div className="font-medium"><EventName row={row} /></div>
              <div className="text-xs mt-1 font-semibold">
                {formatDateRange(row.event_date, row.end_date, formatDayMonth)}
                {' · '}
                {formatTimeRange(row.event_time, row.end_time) || 'Time TBA'}
              </div>
              <div className="text-xs mt-0.5">
                {row.location || 'Venue TBA'}{row.department ? ` · ${row.department}` : ''}
              </div>
              <div className="text-xs mt-1"><EventType type={row.event_type} /></div>
              {row.remarks && <div className="text-xs mt-1 italic line-clamp-2 break-words">{row.remarks}</div>}
            </button>
          )
        })}
      </div>
    </section>
  )
}

function Td({ children, className = '' }) {
  return <td className={`border border-gray-300 px-2.5 py-1.5 align-top leading-snug ${className}`}>{children}</td>
}
