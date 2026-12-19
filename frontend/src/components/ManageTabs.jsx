import { Link, NavLink } from 'react-router-dom'

// The lists the admin manages, one click apart.
export default function ManageTabs() {
  return (
    <div className="flex flex-wrap items-center justify-between gap-3 mb-5">
      <Link to="/admin/schedule" className="text-sm text-gray-500 hover:text-neu-green">← Schedule</Link>
      <nav aria-label="Lists" className="flex items-center gap-1 bg-white border border-gray-200 rounded-lg p-1">
        {[['/admin/venues', 'Venues'], ['/admin/departments', 'Departments']].map(([to, label]) => (
          <NavLink
            key={to}
            to={to}
            className={({ isActive }) => `px-3 py-1 rounded-md text-sm font-medium transition ${isActive ? 'bg-neu-green text-white' : 'text-gray-600 hover:bg-gray-100'}`}
          >
            {label}
          </NavLink>
        ))}
      </nav>
    </div>
  )
}
