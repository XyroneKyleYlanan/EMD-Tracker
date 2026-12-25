import { useEffect, useRef, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import api from '../lib/api'
import { downloadFile } from '../lib/download'
import { useAuth } from '../contexts/auth'
import { useConfirm } from '../contexts/confirm'
import { useToast } from '../contexts/toast'
import EventDetailDrawer from '../components/EventDetailDrawer'
import EventFormDialog from '../components/EventFormDialog'
import ColumnFilter from '../components/ColumnFilter'
import EventBadges, { RescheduledNote } from '../components/EventBadges'
import FilterDialog from '../components/FilterDialog'
import LoadError from '../components/LoadError'
import MenuButton from '../components/MenuButton'
import ReadinessBadge from '../components/ReadinessBadge'
import Select from '../components/Select'
import { FilterIcon, SearchIcon } from '../components/icons'
import { deleteEventQuestion } from '../lib/bookings'
import { today } from '../lib/dates'
import { formatDateRange, formatDayMonth, formatMonthYear, formatTimeRange } from '../lib/format'
import { COLUMNS, choicesFor, matchesFilters, monthFor } from '../lib/scheduleFilters'

const OTHER_COLOR = '#E5E7EB'
const EMD_ONLY = ['type', 'control', 'remarks']
const WIDTHS = { date: 'w-32', time: 'w-36', type: 'w-24', department: 'w-32', venue: 'w-36', control: 'w-28', remarks: 'w-36' }

const isPast = (row) => (row.end_date || row.event_date) < today()

// The office's schedule sheet: every NEU event of a year, colored by
// building. Everyone can view it; only the admin adds and edits events.
export default function SchedulePage() {
  const { user } = useAuth()
  const toast = useToast()
  const confirm = useConfirm()
  const navigate = useNavigate()
  const isAdmin = user.role === 'admin'
  const canExport = isAdmin || user.role === 'officer'
  // Other departments see what's booked, without the EMD's own columns or event panel.
  const isDepartment = user.role === 'department'
  const columns = isDepartment ? COLUMNS.filter(({ key }) => !EMD_ONLY.includes(key)) : COLUMNS

  const [year, setYear] = useState(new Date().getFullYear())
  const [data, setData] = useState(null)
  const [loading, setLoading] = useState(true)
  const [loadError, setLoadError] = useState(null)
  const [search, setSearch] = useState('')
  // Ticked choices per column, e.g. { venue: ['PSB MPH'] }.
  const [filters, setFilters] = useState({})
  const [filtersOpen, setFiltersOpen] = useState(false)
  const [showEarlier, setShowEarlier] = useState(false)
  const sheetRef = useRef(null)
  const [selectedId, setSelectedId] = useState(null)
  // A pencil booking isn't an event yet, so it opens where it's answered.
  const openRow = isDepartment ? undefined : (row) => (row.status === 'pencil' ? navigate(`/${user.role}/bookings`) : setSelectedId(row.id))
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
    if (filtered) params.set('ids', exported.map((row) => row.id).join(','))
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
    if (!(await confirm(deleteEventQuestion(event)))) return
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
  // Pencil bookings hold their slot, so they're listed with the events.
  const start = (row) => `${row.event_date} ${row.event_time || ''}`
  const allRows = [...(data?.events || []), ...(data?.pencil || [])].sort((a, b) => start(a).localeCompare(start(b)))
  const query = search.trim().toLowerCase()
  const shownYear = data?.year ?? year
  const rows = allRows.filter((e) =>
    matchesFilters(e, filters) &&
    (!query || [e.name, e.event_type, e.department, e.location, e.control_number, e.remarks, e.clashes?.length ? 'overlap' : null, e.status === 'pencil' ? 'pencil booked' : null]
      .some((v) => v && v.toLowerCase().includes(query)))
  )
  // The file is the office's record, so it has only real events.
  const exported = rows.filter((row) => row.status !== 'pencil')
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

  // Phones and tablets start this year's list at today too: months of cards take long to scroll past.
  const isThisYear = shownYear === Number(today().slice(0, 4))
  const monthsAhead = months.map((m) => ({ ...m, rows: m.rows.filter((row) => !isPast(row)) })).filter((m) => m.rows.length > 0)
  const earlier = isThisYear && !filtered && !showEarlier ? rows.filter(isPast).length : 0

  // The sheet opens at today. Filtered, it starts at the top, where the number of events is.
  useEffect(() => {
    const sheet = sheetRef.current
    if (!sheet) return
    if (!isThisYear || filtered) {
      sheet.scrollTop = 0
      return
    }
    // The row above it stays in view, so it's clear that there's more before today.
    const next = sheet.querySelector('[data-ahead]')
    sheet.scrollTop = next ? next.offsetTop - 2 * next.offsetHeight : sheet.scrollHeight
  }, [data?.year, isThisYear, filtered, filters, search])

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
            Every NEU event and venue booking{!isAdmin && !isDepartment && ' · View only'}
          </p>
        </div>
        {canExport && (
          <div className="flex flex-wrap items-center gap-2">
            <MenuButton
              label="Export"
              disabled={exported.length === 0}
              items={[
                { label: 'Excel (.xlsx)', hint: 'With the building colors', onClick: () => handleExport('xlsx') },
                { label: 'CSV (.csv)', hint: 'Plain text, opens in any app', onClick: () => handleExport('csv') },
              ]}
              note={filtered ? `Only the ${exported.length} event${exported.length === 1 ? '' : 's'} shown` : null}
            />
            {isAdmin && (
              <MenuButton
                label="Manage"
                items={[
                  { label: 'Venues', hint: 'Buildings, rooms and colors', to: '/admin/venues' },
                  { label: 'Departments', hint: 'Colleges and offices', to: '/admin/departments' },
                ]}
              />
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
        <Select
          label="Year"
          value={year}
          onChange={chooseYear}
          options={years.map((y) => ({ value: y, label: String(y) }))}
          minWidth={112}
          className="flex-shrink-0 w-24 px-3.5 py-2.5 border border-gray-300 rounded-lg bg-white hover:bg-gray-50 text-sm font-medium text-gray-900"
        />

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

        {/* Phones and tablets show cards, which have no column headers to filter from. */}
        <button
          type="button"
          onClick={() => setFiltersOpen(true)}
          aria-label={filterCount ? `Filters, ${filterCount} in use` : 'Filters'}
          className={`lg:hidden flex-shrink-0 p-2.5 border rounded-lg bg-white transition ${filterCount ? 'border-neu-green text-neu-green' : 'border-gray-300 text-gray-500'}`}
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
          {/* Phones and tablets get cards so the event name is visible without sideways scrolling. */}
          <div className="lg:hidden space-y-5">
            {filtered && <ShownCount shown={rows.length} total={allRows.length} onClear={clearAll} />}
            {earlier > 0 && (
              <button type="button" onClick={() => setShowEarlier(true)} className="text-sm font-medium text-neu-green hover:underline">
                Show earlier events ({earlier})
              </button>
            )}
            {earlier > 0 && monthsAhead.length === 0 && <p className="text-sm text-gray-500">No more events in {shownYear}.</p>}
            {(earlier > 0 ? monthsAhead : months).map((month) => (
              <MonthCards key={month.month} month={month} columns={columns} onOpen={openRow} />
            ))}
          </div>

          {/* Like a spreadsheet: the whole year is in it, the headers stay, and it opens at today. */}
          <div ref={sheetRef} className="hidden lg:block relative bg-white rounded-xl border border-gray-300 overflow-auto max-h-[max(24rem,calc(100dvh-19.5rem))] print:max-h-none">
            <table className={`w-full ${isDepartment ? 'min-w-[760px]' : 'min-w-[1080px]'} table-fixed text-[13px] border-separate border-spacing-0`}>
              <colgroup>
                {columns.map(({ key }) => <col key={key} className={isDepartment && key === 'venue' ? 'w-56' : WIDTHS[key]} />)}
              </colgroup>
              <thead className="text-gray-700">
                <tr>
                  <th colSpan={columns.length} className="relative border-b border-gray-300 px-3 py-2 text-center text-lg font-semibold text-gray-900">
                    {shownYear}
                    {filtered && (
                      <span className="absolute inset-y-0 right-3 flex items-center">
                        <ShownCount shown={rows.length} total={allRows.length} onClear={clearAll} />
                      </span>
                    )}
                  </th>
                </tr>
                <tr className="bg-gray-50 text-[11px]">
                  {columns.map((column) => (
                    <th key={column.key} className="sticky top-0 z-10 bg-gray-50 border-b border-r last:border-r-0 border-gray-300 p-0">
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
                  <MonthRows key={month.month} month={month} columns={columns} onOpen={openRow} />
                ))}
                {rows.length === 0 && (
                  <tr><td colSpan={columns.length} className="p-10 text-center text-sm text-gray-500">No events match.</td></tr>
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
          columns={columns}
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

// A pencil booking is a lighter, dashed version of the event it may become.
const PENCIL = 'outline outline-1 outline-dashed -outline-offset-2 outline-gray-500'

function rowColor(row) {
  const color = row.building?.color || OTHER_COLOR
  return row.status === 'pencil' ? `color-mix(in srgb, ${color} 35%, white)` : color
}

// What each column shows for an event.
const CELLS = {
  date: (row) => <Td key="date" className="font-semibold">{formatDateRange(row.event_date, row.end_date, formatDayMonth)}</Td>,
  time: (row) => <Td key="time" className="whitespace-nowrap">{formatTimeRange(row.event_time, row.end_time) || <Muted>TBA</Muted>}</Td>,
  // A click anywhere on the row opens it. The button is for the keyboard.
  event: (row, onOpen) => (
    <Td key="event">
      {onOpen ? <button type="button" className="block w-full text-left"><EventName row={row} /></button> : <EventName row={row} />}
    </Td>
  ),
  type: (row) => <Td key="type" className="text-center"><EventType type={row.event_type} /></Td>,
  department: (row) => <Td key="department">{row.department}</Td>,
  venue: (row) => <Td key="venue">{row.location || <Muted>TBA</Muted>}</Td>,
  control: (row) => <Td key="control" className="break-words">{row.control_number}</Td>,
  remarks: (row) => <Td key="remarks"><Remarks text={row.remarks} /></Td>,
}

function MonthRows({ month, columns, onOpen }) {
  return (
    <>
      <tr>
        <td colSpan={columns.length} className="border-b border-gray-300 px-2.5 py-1.5 bg-gray-100 text-xs font-semibold text-gray-700">
          {month.label} · {month.rows.length} event{month.rows.length === 1 ? '' : 's'}
        </td>
      </tr>
      {month.rows.map((row) => (
        <tr
          key={row.id}
          data-ahead={isPast(row) ? undefined : ''}
          onClick={onOpen && (() => onOpen(row))}
          title={onOpen && (row.status === 'pencil' ? 'Open Bookings' : 'Open event details')}
          className={`text-gray-900 ${onOpen ? 'cursor-pointer hover:brightness-95' : ''} ${row.status === 'pencil' ? PENCIL : ''}`}
          style={{ backgroundColor: rowColor(row) }}
        >
          {columns.map(({ key }) => CELLS[key](row, onOpen))}
        </tr>
      ))}
    </>
  )
}

// Name plus its status badges, the same badges used everywhere else in the app.
function EventName({ row }) {
  // What another department booked for stays private.
  if (!row.name) return <EventBadges event={row} size="sm" />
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

// Small notes on a building-colored row stay gray-800 so they're readable on every color.
function Muted({ children }) {
  return <span className="text-gray-800 italic">{children}</span>
}

function MonthCards({ month, columns, onOpen }) {
  const showType = columns.some(({ key }) => key === 'type')
  return (
    <section>
      <h2 className="text-sm font-semibold text-gray-900 mb-2">
        {month.label} · {month.rows.length} event{month.rows.length === 1 ? '' : 's'}
      </h2>
      <div className="grid gap-2 sm:grid-cols-2">
        {month.rows.map((row) => {
          return (
            <button
              key={row.id}
              type="button"
              onClick={onOpen && (() => onOpen(row))}
              disabled={!onOpen}
              className={`block w-full text-left rounded-lg border px-3 py-2.5 text-sm text-gray-900 ${row.status === 'pencil' ? 'border-dashed border-gray-500' : 'border-black/10'}`}
              style={{ backgroundColor: rowColor(row) }}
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
              {showType && <div className="text-xs mt-1"><EventType type={row.event_type} /></div>}
              {row.remarks && <div className="text-xs mt-1 italic line-clamp-2 break-words">{row.remarks}</div>}
            </button>
          )
        })}
      </div>
    </section>
  )
}

function Td({ children, className = '' }) {
  return <td className={`border-b border-r last:border-r-0 border-gray-300 px-2.5 py-1.5 align-top leading-snug ${className}`}>{children}</td>
}
