import { BADGES } from '../lib/readiness'

const REASON_COLORS = { green: 'text-emerald-700', yellow: 'text-amber-700', red: 'text-rose-700' }

// Why an event has its readiness, e.g. "1 task is overdue".
export function ReadinessReason({ readiness, reason, className = '' }) {
  if (!reason || !REASON_COLORS[readiness]) return null
  return <span className={`block ${REASON_COLORS[readiness]} ${className}`}>{reason}</span>
}

export default function ReadinessBadge({ readiness, size = 'md' }) {
  const cfg = BADGES[readiness] || BADGES.yellow
  const sizeClasses = size === 'sm'
    ? 'text-[10px] px-1.5 py-0.5'
    : 'text-xs px-2 py-0.5'

  return (
    <span className={`inline-flex items-center font-semibold rounded-md border ${cfg.classes} ${sizeClasses}`}>
      {cfg.label}
    </span>
  )
}

