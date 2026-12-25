import { usePageTitle } from '../lib/usePageTitle'

// The card with the NEU logo above it: logging in, and setting a new password.
export default function SignInCard({ title, hint, children }) {
  usePageTitle(title)

  return (
    <main className="min-h-screen bg-gray-50 flex items-center justify-center p-6">
      <div className="w-full max-w-md">
        <div className="flex flex-col items-center gap-3 mb-8">
          <img src={`${import.meta.env.BASE_URL}neu-logo.png`} alt="New Era University" className="w-20 h-20 object-contain" />
          <div className="text-center">
            <h1 className="text-2xl font-semibold text-gray-900">EMD Tracker</h1>
            <p className="text-sm text-gray-500">Events Management Department</p>
            <p className="text-xs text-gray-500 mt-0.5">New Era University</p>
          </div>
        </div>

        <div className="bg-white rounded-xl shadow-md border border-gray-200 p-8">
          <h2 className="text-lg font-semibold text-gray-900 mb-1">{title}</h2>
          <p className="text-sm text-gray-500 mb-6">{hint}</p>
          {children}
        </div>

        <div className="text-center mt-6 space-y-1">
          <p className="text-xs text-gray-500">For New Era University offices only</p>
          <p className="text-[11px] text-gray-500">
            © 2026 EMD Tracker · A Capstone Project at New Era University
          </p>
        </div>
      </div>
    </main>
  )
}

// As tall as the main button, with 16 px text, which phones don't zoom in on.
export const signInInput = 'w-full px-3.5 py-2.5 border border-gray-300 rounded-lg text-base focus:outline-none focus:ring-2 focus:ring-neu-green focus:border-transparent'

export const mainButton = 'block w-full py-2.5 px-4 border border-transparent bg-neu-green hover:bg-neu-green-dark text-white text-center font-medium rounded-lg transition disabled:opacity-60 disabled:cursor-not-allowed'

export function FormError({ children }) {
  return children ? <div role="alert" className="p-3 bg-rose-50 border border-rose-200 rounded-lg text-sm text-rose-800">{children}</div> : null
}
