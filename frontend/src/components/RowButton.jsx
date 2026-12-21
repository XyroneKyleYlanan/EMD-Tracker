// A small text button at the end of a list row. With href, it's a link that looks the same.
export default function RowButton({ children, danger, href, ...props }) {
  const Tag = href ? 'a' : 'button'
  return (
    <Tag
      {...(href ? { href, target: '_blank', rel: 'noopener noreferrer' } : { type: 'button' })}
      {...props}
      className={`text-xs font-medium px-2 py-1 rounded-md transition ${danger ? 'text-rose-700 hover:bg-rose-50' : 'text-gray-700 hover:bg-black/5'}`}
    >
      {children}
    </Tag>
  )
}
