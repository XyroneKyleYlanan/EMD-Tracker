import { createContext, useContext } from 'react'

export const ConfirmContext = createContext(null)

/**
 * Asks "are you sure?" in the app's own window. Waits for the answer:
 *   if (!(await confirm({ title: 'Delete event?', message: '…', action: 'Delete' }))) return
 */
export function useConfirm() {
  return useContext(ConfirmContext)
}
