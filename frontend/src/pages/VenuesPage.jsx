import { useEffect, useState } from 'react'
import api from '../lib/api'
import { useConfirm } from '../contexts/confirm'
import { useToast } from '../contexts/toast'
import Dialog, { Field, inputClass } from '../components/Dialog'
import LoadError from '../components/LoadError'
import ManageTabs from '../components/ManageTabs'
import RowButton from '../components/RowButton'
import Select from '../components/Select'

const NO_BUILDING_COLOR = '#E5E7EB'

// Admin-only: the buildings that color the Schedule, and the venues inside them.
export default function VenuesPage() {
  const toast = useToast()
  const confirm = useConfirm()
  const [data, setData] = useState(null)
  const [loadError, setLoadError] = useState(null)
  const [dialog, setDialog] = useState(null) // { type: 'building' | 'venue' | 'merge', item? }

  function fetchVenues() {
    api.get('/venues')
      .then((res) => { setData(res.data); setLoadError(null) })
      .catch(setLoadError)
  }

  useEffect(() => {
    fetchVenues()
  }, [])

  function saved(message) {
    setDialog(null)
    toast.success(message)
    fetchVenues()
  }

  async function deleteBuilding(building) {
    if (!(await confirm({
      title: `Remove ${building.name}?`,
      message: "Its venues stay, but they'll have no building and show in gray.",
      action: 'Remove',
    }))) return
    try {
      await api.delete(`/buildings/${building.id}`)
      saved(`Building "${building.name}" removed.`)
    } catch {
      toast.error('Failed to remove the building.')
    }
  }

  async function deleteVenue(venue) {
    if (!(await confirm({ title: `Delete ${venue.name}?`, action: 'Delete' }))) return
    try {
      await api.delete(`/venues/${venue.id}`)
      saved(`Venue "${venue.name}" deleted.`)
    } catch (err) {
      toast.error(err.response?.data?.message || 'Failed to delete the venue.')
    }
  }

  if (loadError) {
    return (
      <div className="max-w-4xl mx-auto">
        <LoadError error={loadError} onRetry={() => { setLoadError(null); fetchVenues() }} />
      </div>
    )
  }

  if (!data) {
    return <div className="max-w-4xl mx-auto"><div className="h-64 bg-white rounded-xl border border-gray-200 animate-pulse" /></div>
  }

  const groups = [
    ...data.buildings.map((b) => ({ building: b, venues: data.venues.filter((v) => v.building_id === b.id) })),
    { building: null, venues: data.venues.filter((v) => !v.building_id) },
  ]

  return (
    <div className="max-w-4xl mx-auto">
      <ManageTabs />
      <div className="flex items-start justify-between gap-4 mb-6 flex-wrap">
        {/* Kept narrow so the buttons stay beside the title, as in the original layout. */}
        <div className="max-w-xl">
          <h1 className="text-2xl md:text-3xl font-semibold text-gray-900">Venues</h1>
          <p className="text-sm text-gray-500 mt-1">
            Each building&apos;s color is used for its rows on the Schedule. Venues used by events can&apos;t be deleted; merge duplicates instead.
          </p>
        </div>
        <div className="flex items-center gap-2">
          <button onClick={() => setDialog({ type: 'building' })} className="text-sm border border-gray-300 bg-white hover:bg-gray-50 px-4 py-2 rounded-lg font-medium">
            + Add building
          </button>
          <button onClick={() => setDialog({ type: 'venue' })} className="text-sm bg-neu-green hover:bg-neu-green-dark text-white px-4 py-2 rounded-lg font-medium">
            + Add venue
          </button>
        </div>
      </div>

      {data.buildings.length === 0 && data.venues.length === 0 ? (
        <div className="bg-white rounded-xl border border-gray-200 border-dashed p-10 text-center text-sm text-gray-500">
          No buildings or venues yet. Add a building first, then the venues inside it.
        </div>
      ) : (
        <div className="space-y-4">
          {groups.map(({ building, venues }) => (
            (building || venues.length > 0) && (
              <section key={building?.id ?? 'none'} className="bg-white rounded-xl border border-gray-200 overflow-hidden">
                <header className="flex items-center justify-between gap-3 px-4 py-2.5 bg-gray-50 border-b border-gray-200">
                  <div className="min-w-0 flex items-center gap-2.5">
                    {/* The color of this building's rows on the Schedule. */}
                    <span className="h-4 w-4 rounded flex-shrink-0 border border-black/10" style={{ backgroundColor: building?.color || NO_BUILDING_COLOR }} />
                    <h2 className="text-sm font-semibold text-gray-900 truncate">{building ? building.name : 'No building'}</h2>
                    <span className="text-xs text-gray-500 flex-shrink-0">
                      {venues.length} venue{venues.length === 1 ? '' : 's'}
                    </span>
                  </div>
                  {building && (
                    <div className="flex items-center gap-1">
                      <RowButton onClick={() => setDialog({ type: 'building', item: building })}>Edit</RowButton>
                      <RowButton danger onClick={() => deleteBuilding(building)}>Remove</RowButton>
                    </div>
                  )}
                </header>
                {venues.length === 0 ? (
                  <div className="px-4 py-3 text-xs text-gray-500 italic">No venues in this building yet.</div>
                ) : (
                  <ul className="divide-y divide-gray-100">
                    {venues.map((v) => (
                      <li key={v.id} className="flex items-center justify-between gap-3 px-4 py-2.5">
                        <div className="min-w-0">
                          <div className="text-sm font-medium text-gray-900 truncate">{v.name}</div>
                          <div className="text-xs text-gray-500">{v.events_count} event{v.events_count === 1 ? '' : 's'}</div>
                        </div>
                        <div className="flex items-center gap-1 flex-shrink-0">
                          <RowButton onClick={() => setDialog({ type: 'venue', item: v })}>Edit</RowButton>
                          <RowButton onClick={() => setDialog({ type: 'merge', item: v })}>Merge</RowButton>
                          {v.events_count === 0 && <RowButton danger onClick={() => deleteVenue(v)}>Delete</RowButton>}
                        </div>
                      </li>
                    ))}
                  </ul>
                )}
              </section>
            )
          ))}
        </div>
      )}

      {dialog?.type === 'building' && (
        <BuildingDialog building={dialog.item} buildings={data.buildings} palette={data.palette} onClose={() => setDialog(null)} onSaved={saved} />
      )}
      {dialog?.type === 'venue' && (
        <VenueDialog venue={dialog.item} buildings={data.buildings} onClose={() => setDialog(null)} onSaved={saved} />
      )}
      {dialog?.type === 'merge' && (
        <MergeDialog venue={dialog.item} venues={data.venues} onClose={() => setDialog(null)} onSaved={saved} />
      )}
    </div>
  )
}

function BuildingDialog({ building, buildings, palette, onClose, onSaved }) {
  const usedBy = Object.fromEntries(buildings.filter((b) => b.id !== building?.id).map((b) => [b.color, b.name]))
  const [name, setName] = useState(building?.name || '')
  const [color, setColor] = useState(building?.color || palette.find((c) => !usedBy[c]) || palette[0])
  const [errors, setErrors] = useState({})

  async function submit(e) {
    e.preventDefault()
    try {
      if (building) await api.put(`/buildings/${building.id}`, { name, color })
      else await api.post('/buildings', { name, color })
      onSaved(building ? 'Building updated.' : `Building "${name}" added.`)
    } catch (err) {
      setErrors(err.response?.data?.errors || { _: [err.response?.data?.message || 'Failed to save the building.'] })
    }
  }

  return (
    <Dialog title={building ? 'Edit building' : 'New building'} onClose={onClose} onSubmit={submit} submitLabel={building ? 'Save changes' : 'Add building'} error={errors._?.[0]}>
      <Field label="Name" htmlFor="building-name" error={errors.name?.[0]}>
        <input id="building-name" type="text" required value={name} onChange={(e) => setName(e.target.value)} className={inputClass} placeholder="e.g. CEA Building" />
      </Field>
      <Field label="Color" error={errors.color?.[0]}>
        <div className="grid grid-cols-6 gap-2">
          {palette.map((c) => (
            <button
              key={c}
              type="button"
              onClick={() => setColor(c)}
              aria-label={usedBy[c] ? `Color ${c}, used by ${usedBy[c]}` : `Color ${c}`}
              aria-pressed={c === color}
              title={usedBy[c] ? `Used by ${usedBy[c]}` : undefined}
              className={`relative h-9 rounded-md border ${c === color ? 'ring-2 ring-offset-2 ring-neu-green border-transparent' : 'border-black/10'}`}
              style={{ backgroundColor: c }}
            >
              {usedBy[c] && <span className="absolute top-1 right-1 h-1.5 w-1.5 rounded-full bg-gray-800" />}
            </button>
          ))}
        </div>
        {Object.keys(usedBy).length > 0 && (
          <p className="text-xs text-gray-500 mt-1.5">
            A dot means another building uses that color{usedBy[color] ? `. This one is used by ${usedBy[color]}` : ''}.
          </p>
        )}
      </Field>
      <div className="rounded-md border border-gray-300 px-3 py-2 text-[13px] text-gray-900" style={{ backgroundColor: color }}>
        Preview: how this building&apos;s rows look on the Schedule
      </div>
    </Dialog>
  )
}

function VenueDialog({ venue, buildings, onClose, onSaved }) {
  const [name, setName] = useState(venue?.name || '')
  const [buildingId, setBuildingId] = useState(venue?.building_id ? String(venue.building_id) : '')
  const [errors, setErrors] = useState({})

  async function submit(e) {
    e.preventDefault()
    const payload = { name, building_id: buildingId ? Number(buildingId) : null }
    try {
      if (venue) await api.put(`/venues/${venue.id}`, payload)
      else await api.post('/venues', payload)
      onSaved(venue ? 'Venue updated.' : `Venue "${name}" added.`)
    } catch (err) {
      setErrors(err.response?.data?.errors || { _: [err.response?.data?.message || 'Failed to save the venue.'] })
    }
  }

  return (
    <Dialog title={venue ? 'Edit venue' : 'New venue'} onClose={onClose} onSubmit={submit} submitLabel={venue ? 'Save changes' : 'Add venue'} error={errors._?.[0]}>
      <Field label="Name" htmlFor="venue-name" error={errors.name?.[0]}>
        <input id="venue-name" type="text" required value={name} onChange={(e) => setName(e.target.value)} className={inputClass} placeholder="e.g. CEA Auditorium" />
      </Field>
      <Field label="Building" htmlFor="venue-building" error={errors.building_id?.[0]}>
        <Select
          id="venue-building"
          value={buildingId}
          onChange={setBuildingId}
          options={[{ value: '', label: 'No building (shows in gray)' }, ...buildings.map((b) => ({ value: String(b.id), label: b.name }))]}
        />
      </Field>
      {venue?.events_count > 0 && (
        <p className="text-xs text-gray-500">Renaming updates all {venue.events_count} event{venue.events_count === 1 ? '' : 's'} at this venue.</p>
      )}
    </Dialog>
  )
}

function MergeDialog({ venue, venues, onClose, onSaved }) {
  const others = venues.filter((v) => v.id !== venue.id)
  const confirm = useConfirm()
  const [intoId, setIntoId] = useState('')
  const [error, setError] = useState(null)
  const target = others.find((v) => String(v.id) === intoId)

  async function submit(e) {
    e.preventDefault()
    if (!(await confirm({ title: `Merge ${venue.name} into ${target.name}?`, message: 'This can\'t be undone.', action: 'Merge' }))) return
    try {
      const res = await api.post(`/venues/${venue.id}/merge`, { into_id: Number(intoId) })
      onSaved(`Merged into "${target.name}". ${res.data.moved} event(s) moved.`)
    } catch (err) {
      setError(err.response?.data?.errors?.into_id?.[0] || err.response?.data?.message || 'Failed to merge.')
    }
  }

  return (
    <Dialog title={`Merge "${venue.name}"`} onClose={onClose} onSubmit={submit} submitLabel="Merge" submitDisabled={!intoId}>
      <p className="text-sm text-gray-600">Use this for duplicates, like &ldquo;UHALL&rdquo; and &ldquo;University Hall&rdquo;.</p>
      <Field label="Merge into" htmlFor="merge-into" error={error}>
        <Select
          id="merge-into"
          value={intoId}
          onChange={setIntoId}
          placeholder="Choose a venue…"
          options={others.map((v) => ({ value: String(v.id), label: v.name }))}
        />
      </Field>
      {target && (
        <p className="text-sm text-gray-700 p-3 bg-amber-50 border border-amber-200 rounded-lg">
          {venue.events_count} event{venue.events_count === 1 ? '' : 's'} will move to &ldquo;{target.name}&rdquo;, and &ldquo;{venue.name}&rdquo; will be removed.
        </p>
      )}
    </Dialog>
  )
}
