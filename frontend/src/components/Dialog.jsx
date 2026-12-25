import { useEscapeKey } from '../lib/useEscapeKey'
import { useKeepFocus } from '../lib/useKeepFocus'

export const inputClass = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-neu-green focus:border-transparent'

// A small window with a form: a title, its fields, then Cancel and the main button.
export default function Dialog({ title, onClose, onSubmit, submitLabel, submitDisabled, dismiss = 'Cancel', error, children }) {
  useEscapeKey(onClose)
  const windowRef = useKeepFocus()

  return (
    <div className="fixed inset-0 z-50 flex items-start md:items-center justify-center p-4 md:p-6">
      <div className="fixed inset-0 bg-black/40" onClick={onClose}></div>
      <div ref={windowRef} role="dialog" aria-modal="true" tabIndex={-1} aria-label={title} className="relative bg-white rounded-xl shadow-xl w-full max-w-md outline-none">
        <form onSubmit={onSubmit}>
        <header className="px-6 py-4 border-b border-gray-200">
          <h2 className="text-lg font-semibold text-gray-900">{title}</h2>
        </header>
        <div className="px-6 py-5 space-y-4">
          {children}
          {error && <div className="p-3 bg-rose-50 border border-rose-200 rounded-lg text-sm text-rose-800">{error}</div>}
        </div>
        <footer className="px-6 py-3 border-t border-gray-200 flex items-center justify-end gap-2">
          <button type="button" onClick={onClose} className="text-sm text-gray-600 hover:bg-gray-100 px-3 py-2 rounded-lg transition">{dismiss}</button>
          <button type="submit" disabled={submitDisabled} className="text-sm bg-neu-green hover:bg-neu-green-dark text-white px-4 py-2 rounded-lg font-medium transition disabled:opacity-50">
            {submitLabel}
          </button>
        </footer>
        </form>
      </div>
    </div>
  )
}

export function Field({ label, htmlFor, error, hint, children }) {
  return (
    <div>
      <label htmlFor={htmlFor} className="block text-sm font-medium text-gray-700 mb-1">{label}</label>
      {children}
      {hint && !error && <div className="text-xs text-gray-500 mt-1">{hint}</div>}
      {error && <div className="text-xs text-rose-600 mt-1">{error}</div>}
    </div>
  )
}
