import { useState } from 'react'
import { useEscapeKey } from '../lib/useEscapeKey'
import { useKeepFocus } from '../lib/useKeepFocus'
import { choicesFor } from '../lib/scheduleFilters'
import { FilterChoices } from './ColumnFilter'
import { ChevronDownIcon } from './icons'

// The Schedule's column filters on a phone, one column open at a time.
export default function FilterDialog({ columns, rows, filters, onChange, onClear, onClose, shown }) {
  const [open, setOpen] = useState(null)
  const active = columns.some(({ key }) => filters[key]?.length)
  useEscapeKey(onClose)
  const windowRef = useKeepFocus()

  return (
    <div className="fixed inset-0 z-40 flex items-end lg:hidden">
      <div className="fixed inset-0 bg-black/40" onClick={onClose}></div>
      <div ref={windowRef} role="dialog" aria-modal="true" tabIndex={-1} aria-label="Filters" className="relative w-full max-h-[85%] flex flex-col bg-white rounded-t-xl shadow-xl outline-none">
        <header className="flex items-center justify-between px-4 py-3 border-b border-gray-200">
          <h2 className="text-base font-semibold text-gray-900">Filters</h2>
          {active && (
            <button type="button" onClick={onClear} className="text-sm font-medium text-neu-green">Clear</button>
          )}
        </header>
        <div className="overflow-y-auto divide-y divide-gray-100">
          {columns.map((column) => {
            const selected = filters[column.key] || []
            const isOpen = open === column.key
            return (
              <section key={column.key}>
                <button
                  type="button"
                  onClick={() => setOpen(isOpen ? null : column.key)}
                  aria-expanded={isOpen}
                  className="w-full flex items-center justify-between px-4 py-3 text-sm font-medium text-gray-900"
                >
                  {column.label}
                  <span className="flex items-center gap-2">
                    {selected.length > 0 && <span className="text-neu-green">{selected.length} chosen</span>}
                    <ChevronDownIcon width={14} height={14} className={`text-gray-400 transition ${isOpen ? 'rotate-180' : ''}`} />
                  </span>
                </button>
                {isOpen && (
                  <div className="px-1 pb-2">
                    <FilterChoices choices={choicesFor(column, rows, selected)} selected={selected} onChange={(values) => onChange(column.key, values)} />
                  </div>
                )}
              </section>
            )
          })}
        </div>
        <footer className="p-4 border-t border-gray-200">
          <button type="button" onClick={onClose} className="w-full bg-neu-green hover:bg-neu-green-dark text-white text-sm font-medium px-4 py-2.5 rounded-lg transition">
            Show {shown} event{shown === 1 ? '' : 's'}
          </button>
        </footer>
      </div>
    </div>
  )
}
