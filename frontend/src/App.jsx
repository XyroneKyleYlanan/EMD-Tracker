import { lazy } from 'react'
import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom'
import { AuthProvider } from './contexts/AuthContext'
import { ConfirmProvider } from './contexts/ConfirmContext'
import { ToastProvider } from './contexts/ToastContext'
import ProtectedRoute from './components/ProtectedRoute'
import AppLayout from './components/AppLayout'
import ErrorBoundary from './components/ErrorBoundary'
import ForgotPasswordPage from './pages/ForgotPasswordPage'
import LoginPage from './pages/LoginPage'
import ResetPasswordPage from './pages/ResetPasswordPage'
import ManagerDashboard from './pages/ManagerDashboard'
import StaffDashboard from './pages/StaffDashboard'
import StaffTasksPage from './pages/StaffTasksPage'
import StaffManagementPage from './pages/StaffManagementPage'
import SchedulePage from './pages/SchedulePage'
import VenuesPage from './pages/VenuesPage'
import DepartmentsPage from './pages/DepartmentsPage'
import BookingsPage from './pages/BookingsPage'
import BookVenuePage from './pages/BookVenuePage'
import MyBookingsPage from './pages/MyBookingsPage'

// These bring a calendar and a chart library, so they're downloaded only when they're opened.
const EventsPage = lazy(() => import('./pages/EventsPage'))
const AnalyticsPage = lazy(() => import('./pages/AnalyticsPage'))

function App() {
  return (
    <ToastProvider>
    <ConfirmProvider>
      <AuthProvider>
        <BrowserRouter>
        <ErrorBoundary>
        <Routes>
          <Route path="/login" element={<LoginPage />} />
          <Route path="/forgot-password" element={<ForgotPasswordPage />} />
          <Route path="/reset-password" element={<ResetPasswordPage />} />

          <Route
            path="/admin"
            element={
              <ProtectedRoute allowedRoles={['admin']}>
                <AppLayout />
              </ProtectedRoute>
            }
          >
            <Route index element={<ManagerDashboard />} />
            <Route path="tasks" element={<StaffTasksPage />} />
            <Route path="accounts" element={<StaffManagementPage />} />
            {/* Old address of the Accounts page, kept so saved links still work. */}
            <Route path="staff" element={<Navigate to="/admin/accounts" replace />} />
            <Route path="events" element={<EventsPage />} />
            <Route path="schedule" element={<SchedulePage />} />
            <Route path="bookings" element={<BookingsPage />} />
            <Route path="venues" element={<VenuesPage />} />
            <Route path="departments" element={<DepartmentsPage />} />
            <Route path="analytics" element={<AnalyticsPage />} />
          </Route>

          <Route
            path="/officer"
            element={
              <ProtectedRoute allowedRoles={['officer']}>
                <AppLayout />
              </ProtectedRoute>
            }
          >
            <Route index element={<ManagerDashboard />} />
            <Route path="tasks" element={<StaffTasksPage />} />
            <Route path="events" element={<EventsPage />} />
            <Route path="schedule" element={<SchedulePage />} />
            <Route path="bookings" element={<BookingsPage />} />
            <Route path="analytics" element={<AnalyticsPage />} />
          </Route>

          <Route
            path="/staff"
            element={
              <ProtectedRoute allowedRoles={['staff']}>
                <AppLayout />
              </ProtectedRoute>
            }
          >
            <Route index element={<StaffDashboard />} />
            <Route path="tasks" element={<StaffTasksPage />} />
            <Route path="events" element={<EventsPage />} />
            <Route path="schedule" element={<SchedulePage />} />
            <Route path="bookings" element={<BookingsPage />} />
          </Route>

          <Route
            path="/department"
            element={
              <ProtectedRoute allowedRoles={['department']}>
                <AppLayout />
              </ProtectedRoute>
            }
          >
            <Route index element={<MyBookingsPage />} />
            <Route path="book" element={<BookVenuePage key="new" />} />
            <Route path="bookings/:id/change" element={<BookVenuePage />} />
            <Route path="schedule" element={<SchedulePage />} />
          </Route>

          <Route path="/" element={<Navigate to="/login" replace />} />
          <Route path="*" element={<Navigate to="/login" replace />} />
        </Routes>
        </ErrorBoundary>
      </BrowserRouter>
    </AuthProvider>
    </ConfirmProvider>
    </ToastProvider>
  )
}

export default App
