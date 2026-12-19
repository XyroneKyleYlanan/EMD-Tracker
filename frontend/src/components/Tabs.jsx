// A row of choices where one is always on, e.g. Open / All / Done. Each tab is
// { value, label, Icon? }.
export default function Tabs({ tabs, value, onChange, label, className = '' }) {
  return (
    <div role="group" aria-label={label} className={`flex items-center gap-1 bg-white border border-gray-200 rounded-lg p-1 w-fit max-w-full overflow-x-auto ${className}`}>
      {tabs.map(({ value: tab, label: text, Icon }) => (
        <button
          key={String(tab)}
          type="button"
          aria-pressed={tab === value}
          onClick={() => tab !== value && onChange(tab)}
          className={`flex items-center gap-2 px-3 py-1.5 rounded-md text-sm font-medium whitespace-nowrap transition ${
            tab === value ? 'bg-neu-green text-white' : 'text-gray-600 hover:bg-gray-100'
          }`}
        >
          {Icon && <Icon width={16} height={16} />}
          {text}
        </button>
      ))}
    </div>
  )
}
