import { useCallback, useEffect, useRef, useState } from 'react'
import { useEscapeKey } from '../lib/useEscapeKey'
import { useKeepFocus } from '../lib/useKeepFocus'
import { ConfirmContext } from './confirm'

export function ConfirmProvider({ children }) {
  const [question, setQuestion] = useState(null)

  const confirm = useCallback((options) => new Promise((answer) => {
    setQuestion({ ...options, answer })
  }), [])

  function reply(yes) {
    question.answer(yes)
    setQuestion(null)
  }

  return (
    <ConfirmContext.Provider value={confirm}>
      {children}
      {question && <ConfirmDialog {...question} onReply={reply} />}
    </ConfirmContext.Provider>
  )
}

// `details` is what it's about: a name, then smaller lines under it.
function ConfirmDialog({ title, details, message, action, dismiss = 'Cancel', danger = true, onReply }) {
  const cancelRef = useRef(null)
  useEscapeKey(() => onReply(false))
  const windowRef = useKeepFocus()

  // Cancel has the focus, so pressing Enter by accident never deletes anything.
  useEffect(() => {
    cancelRef.current?.focus()
  }, [])

  return (
    <div className="fixed inset-0 z-[70] flex items-center justify-center p-4">
      <div className="fixed inset-0 bg-black/40" onClick={() => onReply(false)}></div>
      <div ref={windowRef} tabIndex={-1} role="alertdialog" aria-modal="true" aria-labelledby="confirm-title" aria-describedby="confirm-message" className="relative bg-white rounded-xl shadow-xl w-full max-w-sm p-6 outline-none">
        <h2 id="confirm-title" className="text-lg font-semibold text-gray-900 break-words">{title}</h2>
        {details && (
          <div className="mt-3 px-3 py-2.5 bg-gray-50 border border-gray-200 rounded-lg break-words">
            <div className="text-sm font-medium text-gray-900">{details[0]}</div>
            {details.slice(1).filter(Boolean).map((line) => <div key={line} className="text-xs text-gray-600 mt-0.5">{line}</div>)}
          </div>
        )}
        {message && <p id="confirm-message" className="mt-3 text-sm text-gray-600 break-words">{message}</p>}
        <div className="mt-6 flex items-center justify-end gap-2">
          <button ref={cancelRef} type="button" onClick={() => onReply(false)} className="text-sm text-gray-600 hover:bg-gray-100 px-3 py-2 rounded-lg transition focus:outline-none focus-visible:ring-2 focus-visible:ring-neu-green">
            {dismiss}
          </button>
          <button
            type="button"
            onClick={() => onReply(true)}
            className={`text-sm text-white px-4 py-2 rounded-lg font-medium transition ${danger ? 'bg-rose-600 hover:bg-rose-700' : 'bg-neu-green hover:bg-neu-green-dark'}`}
          >
            {action}
          </button>
        </div>
      </div>
    </div>
  )
}
