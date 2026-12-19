// A small text button at the end of a list row.
// On colored building headers, red text is hard to read, so "Remove" stays dark
// until hovered. A Delete that can't be used is plain gray, not a faded red.
export default function RowButton({ children, danger, onColor, ...props }) {
  const colors = onColor
    ? `text-gray-800 hover:bg-white/60 ${danger ? 'hover:text-rose-700' : ''}`
    : danger
      ? 'text-rose-700 hover:bg-rose-50 disabled:text-gray-400 disabled:hover:bg-transparent'
      : 'text-gray-700 hover:bg-black/5'
  return (
    <button
      type="button"
      {...props}
      className={`text-xs font-medium px-2 py-1 rounded-md transition disabled:cursor-not-allowed ${colors}`}
    >
      {children}
    </button>
  )
}
