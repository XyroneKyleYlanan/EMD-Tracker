import { useState } from 'react'
import Dialog, { Field, inputClass } from './Dialog'
import Select from './Select'

const OTHER = '__other'

// Asks why before declining or backing out, since the other side gets the
// answer. The usual `reasons` are one click; anything else can be typed.
export default function ReasonDialog({ title, message, reasons, action, dismiss, onClose, onSend }) {
  const [choice, setChoice] = useState('')
  const [typed, setTyped] = useState('')
  const [error, setError] = useState(null)
  const [sending, setSending] = useState(false)
  const reason = choice === OTHER ? typed.trim() : choice

  async function submit(e) {
    e.preventDefault()
    setSending(true)
    try {
      await onSend(reason)
    } catch (err) {
      setError(err.response?.data?.message || 'Something went wrong. Try again.')
      setSending(false)
    }
  }

  return (
    <Dialog title={title} onClose={onClose} onSubmit={submit} submitLabel={action} dismiss={dismiss} submitDisabled={sending || !reason} error={error}>
      <p className="text-sm text-gray-600">{message}</p>
      <Field label="Reason" htmlFor="reason">
        <Select
          id="reason"
          value={choice}
          onChange={setChoice}
          placeholder="Choose a reason"
          options={[...reasons.map((text) => ({ value: text, label: text })), { value: OTHER, label: 'Other (type it below)' }]}
        />
      </Field>
      {choice === OTHER && (
        <textarea rows={2} maxLength={255} autoFocus value={typed} onChange={(e) => setTyped(e.target.value)} aria-label="Type the reason" className={inputClass} />
      )}
    </Dialog>
  )
}
