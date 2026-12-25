# EMD Tracker — Project Overview

> Architectural reference document. Use this to familiarize yourself or your team with the full app, and as a quick lookup during defense.

---

## High-level

A website where the Events Management Department (EMD) of NEU plans and tracks events, and where the other departments book venues. It replaces the EMD's manual spreadsheet/paper workflow with one system, open from any device with internet.

**Stack:** React + Laravel + MySQL. Online at https://emd-tracker-neu.vercel.app on free plans (sample data). It also runs on one computer without any of the online services, over the office's WiFi.

---

## Architecture (How the pieces talk)

```
┌─────────────┐    HTTP API (JSON)    ┌──────────────┐    SQL    ┌──────────┐
│   Browser   │ ────────────────────▶ │   Laravel    │ ────────▶ │  MySQL   │
│  (React)    │ ◀──────────────────── │   Backend    │ ◀──────── │ Database │
└─────────────┘    Bearer token auth  └──────────────┘           └──────────┘
```

| Part | Online | On one computer |
|---|---|---|
| Website and Laravel | Vercel | Vite on port 5173, `php artisan serve` on port 8000 |
| Database | TiDB Cloud (works like MySQL) | MySQL 8.4 on port 3306 (Laragon) |
| Uploaded files and backups | Backblaze B2, private | A private folder |
| Emails | Gmail | Off, or any email account |
| Assistant | Google Gemini | The same, or off without a key |

The frontend never talks to the database or to any of these services directly. All data flows through our own Laravel REST API, which checks who is asking first.

---

## Backend (Laravel 13 / PHP 8.3 or newer)

**Location:** `C:\laragon\www\EMDTracker\backend\`

### Key folders

| Folder | What's in it |
|---|---|
| `app/Models/` | Eloquent models — `User`, `Department`, `Building`, `Venue`, `Event`, `Task`, `Document`, `Booking`, `Setting` |
| `app/Http/Controllers/Api/` | REST API endpoints, one controller for each part — such as `EventController`, `BookingController`, `VenueController`, `DepartmentController`, `ScheduleController`, `AnalyticsController`, `AssistantController`, `PasswordResetController` |
| `app/Http/Middleware/` | `EnsureUserHasRole` (role gates), `ForceJsonResponse` (forces JSON on `/api/*`), `CompletePastEvents`, `DailyBackup` |
| `app/Services/` | The rules: `VenueSlots` and `VenueClashes` (no double bookings), `Bookings` (approvals and the waitlist), `DepartmentNames`, `ScheduleExport`, `ScheduleImport`, `Backup`, `Emails` |
| `app/Ai/` | The assistant and the lookups it can use |
| `app/Services/EventClassifier.php` | **The rule-based readiness classifier** |
| `database/migrations/` | Database schema definitions |
| `database/seeders/` | Demo data: 10 users, 5 events with 18 tasks, a sample schedule, and a year and a half of made-up past events |
| `routes/api.php` | All API routes with their role guards |
| `resources/views/pdf/event-report.blade.php` | PDF template for event reports |

### Auth flow (Laravel Sanctum)

1. User POSTs `/api/login` with email + password
2. Laravel verifies credentials → returns a bearer token + user object
3. Frontend stores token in `localStorage`
4. Every subsequent request includes `Authorization: Bearer <token>` header
5. The `auth:sanctum` middleware validates the token; the `role:admin,officer` middleware checks role-based access

---

## Frontend (React 19 / Vite / Tailwind v4)

**Location:** `C:\laragon\www\EMDTracker\frontend\`

### Key folders

| Folder | What's in it |
|---|---|
| `src/pages/` | One file per page — `LoginPage`, `ManagerDashboard` (Home for the Admin and Officer), `StaffDashboard`, `EventsPage`, `SchedulePage`, `BookingsPage`, `BookVenuePage`, `MyBookingsPage`, `StaffTasksPage`, `AnalyticsPage`, `StaffManagementPage` (Accounts), `VenuesPage`, `DepartmentsPage`, and the password pages |
| `src/components/` | Reusable bits — such as `AppLayout`, `Assistant` (the chat), `EventCalendarView`, `EventDetailDrawer`, `EventFormDialog`, `ColumnFilter`, `DatePicker`, `Select`, `TaskRow`, `ReadinessBadge` |
| `src/contexts/` | Global state — `AuthContext` (current user + token), `ToastContext` (notifications), `ConfirmContext` ("Are you sure?" windows) |
| `src/lib/` | Helpers — `api.js` (axios instance), `download.js` (PDF/file downloads), `format.js` (date/time formatting), `calendar.js` (Google Calendar), `analytics.js`, `assistant.js` |
| `public/neu-logo.png` | The official NEU seal (also used as favicon) |

### App entry → routes

`App.jsx` is the root. It wraps everything in `ToastProvider` → `AuthProvider` → `BrowserRouter`, then defines all routes with role-based protection via `ProtectedRoute`.

---

## Database (MySQL)

Database name: `emd_tracker` — 18 tables: the 9 below are ours, and Laravel uses the other 9 (logins, password links, cache, queued jobs and the list of database changes).

```
users (id, name, email, password, role, is_active, ...)
  │
  │ created_by ┐                   ┌─ assigned_to ──┐
  │            ▼                   ▼                │
  │         events (id, name, event_type, venue_id, │
  │            ▲    event_date, event_time, status, │
  │            │    original_date, created_by, ...) │
  │            │                                    │
  │            │ event_id                           │
  │            │                                    │
  │            ├──── tasks (id, name, description,  │
  │            │       due_date, status, priority,  │
  │            │       assigned_to) ────────────────┘
  │            │
  │            └──── documents (id, file_name, file_path,
  │                    file_size, mime_type, uploaded_by)
  │
users ── department_id ──▶ departments (id, name, short_name, other_names, is_active)

events ── venue_id ──▶ venues (id, name, building_id) ──▶ buildings (id, name, color)

bookings (id, name, department_id, user_id, venue_id, event_date, event_time,
          end_time, status, event_id once approved, ...)

settings (id, key, value) ◀── seeded with school year config (unused but harmless)
```

**Design rationale:**
- `users` has 4 roles (admin/officer/staff/department) via an enum column. A department account belongs to one row of `departments`
- `bookings` holds what departments ask for. An approved one becomes a normal event and links to it, so events, analytics and exports never see unapproved ones
- An event's People is everyone with a task on it, so no separate staff list is stored (the old `event_staff` table was removed in Capstone 2)
- `tasks` has `assigned_to` directly (one owner per task — clear accountability in a small office); anyone can own a task, whatever their role
- `documents` are linked to events with `cascadeOnDelete` so deleting an event cleans up its docs
- All foreign keys use `cascadeOnDelete` or `nullOnDelete` to maintain referential integrity

---

## Event Readiness (Rule-Based Classifier)

**File:** `app/Services/EventClassifier.php`

Clean if/elif logic. No machine learning, no outside service and no data training; the assistant has nothing to do with it:

```
1. If event is cancelled → "cancelled"; if completed → "completed"
2. If the EMD only schedules it (doesn't prepare it) → "scheduled"
3. If event has 0 tasks → return "yellow" (nothing planned yet)
4. If every task is done → return "green" (nothing left to do, however close the date)
5. Compute: days to go, % done, overdue tasks, open tasks with no owner
6. Check RED conditions first:
   - any task is overdue (past its due date, not done), OR
   - days to go ≤ 2 and work is still open, OR
   - days to go ≤ 7 and (% done < 40 OR most open tasks have no owner)
7. Check YELLOW conditions second:
   - days to go ≤ 14 and % done < 70, OR
   - any open task has no owner
8. Otherwise → return "green"
```

Progress is only judged as the event gets close, so an event planned weeks ahead isn't flagged just because work hasn't started; an overdue task is flagged at any time. Each result comes with a short reason ("1 task is overdue", "60% done, 14 days to go") shown in the event panel, on Home and in the PDF report.

The Event model's `readiness` accessor delegates to this service. Called automatically every time an event is fetched — the readiness color updates **live** as tasks change status.

---

## User Roles & Permissions

| Role | Can do | Cannot do |
|---|---|---|
| **Administrator** | Everything: manage user accounts, event details (date, time, venue), venues, tasks, documents, analytics, reports, Excel export | (nothing restricted) |
| **Officer** | Answer bookings; event preparation: add, edit and assign tasks; upload documents (only the Administrator deletes them); view analytics; export the Schedule to Excel | Edit event details or delete events; manage user accounts or venues |
| **Staff** | See every event and the Schedule; update the status of their own tasks; download reports and documents; change own password | Create or edit events or tasks, assign tasks, view analytics, manage users |
| **Department** | Book venues, join a waitlist, change or cancel its own bookings; see a short version of the Schedule | Open the EMD's events, tasks, files, reports or analytics; see what another department booked for |

Everyone in the EMD, whatever their role, can be given tasks and has a **My tasks** page: the EMD is a small office where everyone handles events.

Role enforcement happens in **two places**:
- **Backend:** middleware on routes (`role:admin,officer`)
- **Frontend:** `ProtectedRoute` component checks user role before rendering pages

This double-gating means a malicious user can't bypass the UI to hit forbidden endpoints. On top of the role checks, the backend also checks each record: staff see every event but can only update their own tasks, and a department can only change its own bookings (HTTP 403 otherwise). Deactivating an account signs it out everywhere, and an administrator can't deactivate or demote themselves, so there's always at least one active admin.

### Historical record protection

At the start of every API request, the backend marks events that have ended as "Completed" (`CompletePastEvents` middleware), so the lock never depends on which page someone opened first. Once an event is Completed, the event and its tasks are **locked**:
- Staff and Officers can no longer edit the event, or change status, edit, delete, or add tasks
- Only an Administrator can modify completed events and their task records (a "break glass" path for genuine corrections). If an Administrator moves a completed event to a future date, it reopens as Upcoming
- Any status change an Admin makes to a completed event requires explicit confirmation
- Enforced on the backend (HTTP 403) — cannot be bypassed via the UI

This protects the integrity of post-event reports. Key files: `CompletePastEvents.php`, `EventController.php`, `TaskController.php` (backend checks), `TaskRow.jsx` and `EventDetailDrawer.jsx` (UI lock state).

### Event status

Every event moves through one lifecycle, shown with the same badges on every page:
- **Upcoming → Ongoing → Completed** happens automatically. An event is ongoing from its start time on the first day to its end time on the last day (the whole day if no times are set), and completed once it ends.
- **Cancelled** is set by an administrator in the edit form and can be undone. A cancelled event stays on the schedule, struck through; its tasks are put on hold.
- **Rescheduled** is a mark, not a status: when the start date or time changes, the form asks whether the event was moved or the date was entered wrong. A moved event remembers where it was first scheduled ("Rescheduled from Fri, Oct 3") and still becomes ongoing and completed like any other event.

**No double bookings:** two bookings clash when they're at the same venue and room (or one takes the whole venue), on overlapping days, at overlapping times (no time means all day). Rooms are compared by their numbers, so "rm 101" and "Room 101" are the same, and "Rooms 504-507" has Room 505 in it. The form says a slot is taken while it's being chosen, and the server refuses to save one. The check and the save happen while the venue is locked, so two people saving at the same moment can't both get it. Cancelled events don't count; older overlaps stay marked "Overlap" until someone moves one. Key files: `VenueClashes.php` (the rule) and `VenueSlots.php` (refusing it).

**The Schedule page** works like a spreadsheet: the whole year is in it, the column headers stay in view, and it opens at today. Phones and tablets show cards instead, from today on, with "Show earlier events".

**Online booking:** a department's booking is penciled in and holds its slot until an Admin or Officer answers. If the slot is taken, the department can join a waitlist. Whenever a slot is freed, the first in line whose hours fit gets it, in the same step, and the EMD still approves it. Before approving, the EMD sees what else is on in the same building at that time. That never blocks: NEU has hundreds of rooms, typed by hand, so the system refuses the clear clashes and the EMD decides the rest. Key file: `Bookings.php`.

Only upcoming, completed and cancelled are stored; "ongoing" is worked out from the date and time, so it can never be out of date. Every event is also **Internal** (an NEU event) or **External** (an outside organizer), shown in its own column on the Schedule. Key files: `Event.php`, `EventController.php`, `EventBadges.jsx`, `EventFormDialog.jsx`.

---

## The Features

The first four are from the Capstone 1 briefing. The rest were required by the panel at the Capstone 2 defense.

| # | Feature | Key files |
|---|---|---|
| 1 | **Event Planning & Scheduling** (Calendly-style calendar + list view) | `EventController.php`, `EventsPage.jsx`, `EventCalendarView.jsx`, `EventListView.jsx` |
| 2 | **Task & Staff Assignment Tracking** | `TaskController.php`, `TaskRow.jsx`, `TaskFormDialog.jsx`, `EventDetailDrawer.jsx` |
| 3 | **Rule-Based Event Readiness Classification + Analytics** | `EventClassifier.php`, `AnalyticsController.php`, `AnalyticsPage.jsx`, `ReadinessDonut.jsx` |
| 4 | **Reports & Document Management** | `ReportController.php`, `DocumentController.php`, `event-report.blade.php`, `EventDetailDrawer.jsx` |
| 5 | **No Double Bookings** | `VenueSlots.php`, `VenueClashes.php` |
| 6 | **Online Booking and Waitlist** for every department | `BookingController.php`, `Bookings.php`, `BookVenuePage.jsx`, `BookingsPage.jsx` |
| 7 | **Assistant** (a chatbot that answers from the live schedule and prepares bookings) | `app/Ai/Assistant.php`, `app/Ai/Tools/`, `Assistant.jsx` |
| 8 | **Add to Google Calendar** | `frontend/src/lib/calendar.js` |
| 9 | **Forgot Password** by email | `PasswordResetController.php`, `ForgotPasswordPage.jsx` |

The panel also required the website itself, more useful analytics, filters on every Schedule column, and a question before anything important.

---

## Files Panelists Might Ask About

| Question | File to show |
|---|---|
| "How is readiness decided?" | `backend/app/Services/EventClassifier.php` |
| "How does the chatbot get its answers?" | `backend/app/Ai/Assistant.php` and the lookups in `backend/app/Ai/Tools/` |
| "How do you prevent double bookings?" | `backend/app/Services/VenueSlots.php` |
| "How does the waitlist work?" | `backend/app/Services/Bookings.php` |
| "How does authentication work?" | `backend/app/Http/Controllers/Api/AuthController.php` |
| "Show me the database schema." | `backend/database/migrations/` (browse the folder) |
| "How do roles work?" | `backend/app/Http/Middleware/EnsureUserHasRole.php` + `routes/api.php` |
| "How does the frontend talk to the backend?" | `frontend/src/lib/api.js` (axios + interceptors) |
| "How does role-based UI work?" | `frontend/src/components/ProtectedRoute.jsx` |
| "How is the readiness color shown in the calendar?" | `frontend/src/components/EventCalendarView.jsx` |
| "How are PDF reports generated?" | `backend/app/Http/Controllers/Api/ReportController.php` + `resources/views/pdf/event-report.blade.php` |
| "Where is the routes file?" | `backend/routes/api.php` |
| "How do you know it works?" | `backend/tests/` (run `php artisan test`) |
| "How is data seeded for the demo?" | `backend/database/seeders/DatabaseSeeder.php` |
| "How does Analytics know which department an event belongs to?" | `backend/app/Services/DepartmentNames.php` |

---

## Compliance with Professor's Rules

Capstone 1 and the Capstone 2 defense followed the first rules: no outside services, local hosting only, and four features. The panel at the Capstone 2 defense then required a website for the whole university and a chatbot, and the professor told the group to follow the panel.

| First rule | Now |
|---|---|
| No external service APIs | Changed by the panel. The features are still our own Laravel API; outside services only host it, keep its files, send its emails and write the assistant's answers |
| No machine learning | Readiness is still hardcoded if/elif rules (`EventClassifier.php`). Only the assistant uses an AI service, as the panel asked |
| No data training | Still true. We train no model: the assistant looks up the live data for each question |
| Local hosting only | Changed by the panel. It's a website, and it still runs on one computer too |
| LAN access | Still possible at `http://<laptop-ip>:5173` |
| Build everything from scratch | Backend, frontend and database are all custom-built |
| UI component libraries allowed | Uses FullCalendar, Recharts and Tailwind, which are visual tools |
| Exactly 4 features | Changed: the professor allowed more if they fit the client's needs, and the panel required some |

---

## Numbers Worth Memorizing for Defense

- **18 database tables**: 9 of our own and 9 that Laravel uses
- **61 API routes**
- **288 automated tests** (`php artisan test`), plus 16 for the website (`npm test`)
- **4 user roles**: Administrator, Officer, Staff and Department
- **About 100 lines** of readiness rules, including the reason shown with each result
- **10 demo users** + about **330 made-up events** + **18 demo tasks** in the seeder
- **Laravel 13 / React 19 / MySQL 8.4**, on PHP 8.3 or newer (8.4 online)

---

## Demo Login Credentials

All accounts use password: **`password123`**

| Role | Email |
|---|---|
| Administrator | `admin@emd.test` |
| Officer | `maria.officer@emd.test` |
| Officer | `juan.officer@emd.test` |
| Staff | `anna.staff@emd.test` |
| Staff | `mark.staff@emd.test` |
| Staff | `joy.staff@emd.test` |
| Staff | `paolo.staff@emd.test` |
| Staff | `liza.staff@emd.test` |
| Staff | `ben.staff@emd.test` |
| Staff | `carla.staff@emd.test` |
| Department (CAS) | `cas@emd.test` |
| Department (CED) | `ced@emd.test` |

---

## Recommended Demo Flow (for defense)

1. **Login as admin** → tour the dashboard stats
2. **Accounts** → show user CRUD (admin-only, demonstrates role gating)
3. **Events** → show Calendly-style calendar with classification colors
4. **Click into Sports Fest** → show tasks → mark some Done → close drawer
5. **Click Freshmen Orientation** → mark tasks done → close drawer → watch it turn GREEN
6. **Analytics** → show bookings per venue and department, click a venue to see which departments booked it, the busiest months, the year dropdown, the donut chart
7. **Open an event** → click **Download report** → show downloaded PDF
8. **Log out** → log in as **staff** to show role gating (no Accounts/Analytics in the menu)
9. **Click user menu** → demonstrate Change Password
10. **Log in as a department** → book a venue, then approve it as the Officer
11. **Open the assistant** → ask which days are free, then tell it to book

---

## Related Documents

- `README.md` (main folder) — Setup guide for teammates and panel
- `ROADMAP.md` (main folder) — Phased build log and decision log
- `docs/OVERVIEW.md` — This document
- `docs/revisions/` — Designs of what the panel required: online booking, going online, the assistant and the analytics
- `docs/paper/CAPSTONE_PAPER_REFERENCE.md` — Facts and materials for writing the Capstone 2 paper
