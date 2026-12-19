import { useState } from 'react'
import Dialog, { Field, inputClass } from './Dialog'

// Asks why before declining or backing out, since the other side gets the answer.
export default function ReasonDialog({ title, message, placeholder, action, dismiss, onClose, onSend }) {
  const [reason, setReason] = useState('')
  const [error, setError] = useState(null)
  const [sending, setSending] = useState(false)

  async function submit(e) {
    e.preventDefault()
    setSending(true)
    try {
      await onSend(reason.trim())
    } catch (err) {
      setError(err.response?.data?.message || 'Something went wrong. Try again.')
      setSending(false)
    }
  }

  return (
    <Dialog title={title} onClose={onClose} onSubmit={submit} submitLabel={action} dismiss={dismiss} submitDisabled={sending || !reason.trim()} error={error}>
      <p className="text-sm text-gray-600">{message}</p>
      <Field label="Reason" htmlFor="reason">
        <textarea id="reason" rows={2} maxLength={255} autoFocus value={reason} onChange={(e) => setReason(e.target.value)} placeholder={placeholder} className={inputClass} />
      </Field>
    </Dialog>
  )
}
