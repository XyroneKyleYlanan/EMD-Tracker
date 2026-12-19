import { useState } from 'react'
import { useConfirm } from '../contexts/confirm'

/**
 * Closing a form asks first when something was typed, so a click outside the
 * window or the Escape key can't lose it.
 */
export function useCloseForm(values, onClose) {
  const confirm = useConfirm()
  const now = JSON.stringify(values)
  const [first] = useState(now)

  return async function close() {
    if (now !== first && !(await confirm({
      title: 'Discard your changes?',
      message: 'What you entered here won\'t be saved.',
      action: 'Discard',
      dismiss: 'Keep editing',
    }))) return
    onClose()
  }
}
