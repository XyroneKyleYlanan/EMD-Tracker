// A small text button at the end of a list row.
export default function RowButton({ children, danger, ...props }) {
  return (
    <button
      type="button"
      {...props}
      className={`text-xs font-medium px-2 py-1 rounded-md transition ${danger ? 'text-rose-700 hover:bg-rose-50' : 'text-gray-700 hover:bg-black/5'}`}
    >
      {children}
    </button>
  )
}
