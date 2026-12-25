# EMD Tracker — Project Roadmap

> Capstone project (Capstone 1 build complete; Capstone 2 in progress). Web app for the Events Management Department of New Era University.
> Tech stack: React + Vite + Tailwind (frontend) · Laravel + Sanctum (backend) · MySQL · Laragon (LAN).
> Always pick up from the last unchecked task. Mark `[x]` when complete.

---

## Project Locations
- Project root: `C:\laragon\www\EMDTracker\`
- Backend: `C:\laragon\www\EMDTracker\backend\` (Laravel)
- Frontend: `C:\laragon\www\EMDTracker\frontend\` (React + Vite)
- Backend URL (dev): `http://emdtracker.test/` or `http://localhost/EMDTracker/backend/public/`
- Frontend URL (dev): `http://localhost:5173/`

## Confirmed Decisions (do not revisit)
- Stack: React + Tailwind + Laravel + MySQL + Laragon (LAN-only)
- Auth: Laravel Sanctum, tokens in localStorage
- Classification priority: RED → YELLOW → GREEN; 0-task event = YELLOW; all tasks done = GREEN; past event = "Completed"
- Calendar: FullCalendar or react-big-calendar (UI library, allowed)
- Charts: Recharts (UI library, allowed)
- PDF: barryvdh/laravel-dompdf (Composer package, local generation)
- Brand: Muted NEU dark green primary, gold sparingly as accent, distinct red/amber/emerald hues for status badges
- Mobile: list view default below 768px; calendar grid default on desktop
- Account creation: admin-only; staff can change own password
- Document upload: PDF/DOCX/XLSX/JPG/PNG, max 10 MB, stored privately in `storage/app/private` and downloaded only through the authenticated API (moved from `storage/app/public` in Phase 9)
- School year: configurable in admin settings, default August–May

---

## Phase 0 — Environment & Project Setup
- [x] Verify PHP 8.x, Composer, Node.js, npm, Laragon, MySQL
- [x] Create project folder at `C:\laragon\www\EMDTracker\`
- [x] Create ROADMAP.md
- [x] Initialize Laravel backend in `backend/`
- [x] Install Laravel Sanctum + HasApiTokens trait on User model
- [x] Configure backend `.env` (DB connection, app URL, app name)
- [x] Create MySQL database `emd_tracker`
- [x] Run initial migrations to confirm DB connection
- [x] Initialize React + Vite frontend in `frontend/`
- [x] Install Tailwind CSS v4 + @tailwindcss/vite plugin
- [x] Install axios
- [x] Configure frontend `.env` (VITE_API_BASE_URL)
- [x] Add /api/ping route + ping UI; verify backend (curl 200 OK)
- [x] User confirms browser shows green status card at http://localhost:5173

**Phase 0 complete — 2026-05-16. Full stack operational.**

## Phase 1 — Database Schema & Migrations
- [x] `users` table (extended: role enum, is_active)
- [x] `events` table (name, description, venue, event_date, event_time, budget, status, created_by)
- [x] `tasks` table (event_id, name, description, due_date, status, priority, assigned_to)
- [x] `event_staff` pivot (event_id, user_id, unique)
- [x] `documents` table (event_id, uploaded_by, file_name, file_path, file_size, mime_type)
- [x] `settings` table (key unique, value)
- [x] All Eloquent models with fillable, casts, relationships, role helpers
- [x] DatabaseSeeder: 1 admin + 2 officers + 7 staff + 5 events + 18 tasks + 1 document + 3 settings
- [x] Seed data covers all readiness categories for demo (Completed, On Track, At Risk, Critical, 0-task YELLOW)

**Phase 1 complete — 2026-05-16. Schema and demo data verified.**

## Phase 2 — Authentication & Role-Based Access (Sanctum)
- [x] POST /api/login, /api/logout, /api/change-password, GET /api/me
- [x] EnsureUserHasRole middleware + role alias registered in bootstrap/app.php
- [x] Admin-only user CRUD endpoints (apiResource users)
- [x] ForceJsonResponse middleware prepended to api group (fixes Accept header issue)
- [x] AuthenticationException renders as 401 JSON (no redirect to /login web route)
- [x] React Router setup with /login, /admin, /officer, /staff routes
- [x] AuthProvider with token in localStorage + persistent user state
- [x] axios interceptor (Bearer token + 401 redirect)
- [x] ProtectedRoute with allowedRoles role gating
- [x] Branded login page (NEU green theme)
- [x] Placeholder dashboards per role + logout button
- [x] All 3 roles tested in browser, role gate verified

**Phase 2 complete — 2026-05-16. Authentication and role-based access verified end-to-end.**

## Phase 3 — Dashboards & Layout Shell
- [x] Backend: DashboardController with admin/officer/staff endpoints + role gating
- [x] AppLayout shell: sticky top bar + sidebar (md+) + bottom nav (mobile)
- [x] Inline SVG icon library (icons.jsx)
- [x] Reusable StatCard + QuickNavCard components
- [x] AdminDashboard: 4 stat cards + 4 quick-action cards
- [x] OfficerDashboard: same stats (read-only) + 2 quick actions
- [x] StaffDashboard: personal stats + My Tasks list + My Events grid
- [x] ComingSoon placeholder for routes not yet built
- [x] Loading skeletons on all data fetches
- [x] Mobile responsive verified

**Phase 3 complete — 2026-05-16. App now looks like a real product.**

## Phase 4 — Feature 1: Events (Calendar + List View)
- [x] Event readiness accessor on Event model (RED → YELLOW → GREEN priority, 0-task = YELLOW, past = Completed)
- [x] EventController: index/show/store/update/destroy + auto-complete past upcoming events on index
- [x] Routes: read for all auth, write for admin+officer, delete admin-only
- [x] UserController index/show relaxed to admin+officer for staff assignment dropdown
- [x] FullCalendar (@fullcalendar/react + daygrid + interaction) installed
- [x] EventsPage with calendar/list view toggle (mobile auto-switches to list <768px)
- [x] EventCalendarView with custom eventContent (smaller pills, hover tooltip, lift animation)
- [x] EventListView with EventCard grid
- [x] ReadinessBadge component (On Track / At Risk / Critical / Completed)
- [x] EventDetailDrawer (slides from right, shows event + tasks + staff + docs placeholder)
- [x] EventFormDialog (create/edit form with staff multi-select)
- [x] Polished FullCalendar styling to match NEU brand (light theme, green active state)
- [x] Shared format.js utility (12-hour time, friendly dates) used everywhere

**Phase 4 complete — 2026-05-16. Centerpiece feature working with full polish.**

## Phase 5 — Feature 2: Tasks & Staff Assignment
- [x] TaskController: index (per event) / store / update / updateStatus / destroy / myTasks
- [x] Staff can update status of own tasks only; admin/officer can update any
- [x] Admin+officer can create/edit/delete tasks
- [x] TaskRow component with inline status dropdown + edit/delete (permission-aware)
- [x] TaskFormDialog (create/edit with assignee + priority + status)
- [x] EventDetailDrawer updated to use TaskRow + "+ Add task" + onChanged callback
- [x] StaffTasksPage with stat cards + status filter tabs + TaskRow list
- [x] EventsPage refetches on drawer onChanged → calendar colors update live as tasks complete

**Phase 5 complete — 2026-05-16. Live readiness updates verified.**

## Phase 6 — Feature 3: Rule-Based Classification + Analytics
- [x] EventClassifier service class (App\Services\EventClassifier) with RED → YELLOW → GREEN priority
- [x] Event model readiness accessor delegates to EventClassifier
- [x] GET /api/analytics?period=week|month|all (admin + officer only)
- [x] AnalyticsController returns stats + distribution + top 5 urgent
- [x] Recharts installed for donut chart
- [x] AnalyticsPage with period filter buttons + 4 stat cards + donut + top urgent list
- [x] ReadinessDonut component with center "Total Events" overlay + clean hover tooltip
- [x] Routes wired for /admin/analytics and /officer/analytics
- [x] Edge cases verified: 0-task events show YELLOW, past events show Completed

**Phase 6 complete — 2026-05-16. AI feature + analytics dashboard fully live.**

## Phase 7 — Feature 4: Reports & Document Management
- [x] barryvdh/laravel-dompdf installed (v3.1)
- [x] storage:link symlink created for public file access
- [x] DocumentController: index/store/download/destroy
- [x] ReportController + Blade PDF template with EMD branding, readiness badge, stats, staff, tasks, docs
- [x] Routes: upload/delete admin+officer; download/report for all authenticated
- [x] Validation: PDF/DOC/DOCX/XLS/XLSX/JPG/PNG, max 10MB, on both frontend and backend
- [x] Frontend: document upload/list/delete UI in EventDetailDrawer (multipart/form-data)
- [x] Frontend: "Generate Report" button in drawer footer with blob download
- [x] Shared downloadFile helper in lib/download.js for authenticated PDF/file downloads
- [x] PDF polish: single readiness badge at top, status in details, bigger title, dark text

**Phase 7 complete — 2026-05-16. All four briefing features implemented.**

## Phase 8 — Polish, Responsiveness, LAN Demo Prep
- [x] Loading skeletons + empty states in all data fetches (done throughout phases)
- [x] Form validation messages (handled per-form via field-level errors)
- [x] Toast notification system (ToastProvider + useToast hook) + slide-in animation
- [x] Toasts wired into TaskRow, EventDetailDrawer, EventsPage for status/upload/delete/save
- [x] Vite dev server proxies /api and /storage to Laravel (relative API URL works from any device)
- [x] Vite binds host:true → accessible on LAN as http://<laptop-ip>:5173
- [x] LAN test verified from second device on same WiFi
- [x] README.md with setup, demo credentials, reset command, project structure
- [x] Demo data reset documented: `php artisan migrate:fresh --seed`

**Phase 8 complete — 2026-05-16. Project shipped.**

---

# 🎯 PROJECT COMPLETE — 2026-05-16

All 8 phases done. All 4 required features delivered. Full stack working end-to-end on LAN.

### Next steps before defense:
1. Reset demo data: `php artisan migrate:fresh --seed`
2. Verify both servers start (Laravel `php artisan serve` + frontend `npm run dev`)
3. Test the demo flow end-to-end with each role
4. Practice the "AI feature live demo" — log in as admin, open Sports Fest, mark tasks done, watch calendar color change
5. Print or PDF the ROADMAP and feature briefing for the panel

---

# Capstone 2

## Phase 9 — Post-review hardening
- [x] Deactivated accounts rejected on every route (Sanctum token check) + tokens revoked on deactivation
- [x] Staff limited to events they're assigned to (event staff or task) across events, tasks, documents, reports, staff dashboard
- [x] Past events marked Completed at the start of every API request (`CompletePastEvents` middleware), not only when /events or /analytics loads
- [x] Completed events locked for officers at the event level too; event status now follows the date (admin rescheduling reopens)
- [x] Classifier: all tasks done = GREEN regardless of days remaining
- [x] Timezone set to Asia/Manila; event/task dates serialized as plain `YYYY-MM-DD`
- [x] PDF report filename slugged (names containing "/" no longer crash)
- [x] Admin can't deactivate or demote themselves (backend + disabled form fields)
- [x] Documents moved to private storage; `file_path` hidden from API responses
- [x] Seeder generates the sample Foundation Day PDF so its download works on a fresh clone
- [x] Only active staff can be newly assigned to events and tasks
- [x] Analytics "Top 5 most urgent" ranked by readiness, then date
- [x] Login rate limited (10 attempts/minute)
- [x] Frontend: dates shown correctly in any browser timezone, stay logged in if backend is briefly down, mobile nav spacing
- [x] Automated test suite: 30 PHPUnit tests (`php artisan test`)

## Phase 10 — Capstone 2 improvements
- [x] Task detail view: click a task (event drawer or My Tasks) to see its description, assignee, due date, priority, and event; Edit shortcut for admin/officer
- [x] Schedule page (client request): sheet-style view of every NEU event, one tab per year, grouped by month, colored by building, searchable; phone card layout; everyone views, admin edits
- [x] Managed venue list linked to buildings (with the client's sheet colors); admins add new venues straight from the event form; free-text room/details
- [x] New event fields: department (with suggestions), end date (multi-day), end time, control #, remarks; times optional
- [x] "The EMD prepares this event" switch: off = "Scheduled" (left out of readiness charts); adding a task switches it on; existing readiness rules unchanged for prepared events
- [x] Cancelled status: cancelled events stay on the schedule, struck through, and are left out of readiness
- [x] Event details are admin-only; officers handle preparation (tasks, documents, reports)
- [x] Events page defaults to EMD-prepared events, with an "All events" toggle
- [x] Sheet-style Schedule table: gridlines, full building colors matching the legend, centered year title, consistent readiness/cancelled badges
- [x] Year tabs show the current and upcoming years (the EMD's focus); past years move into a "Past years" dropdown; past events are never deleted
- [x] Schedule and Analytics ignore out-of-order responses when switching year/period quickly
- [x] Venues page (admin, from the Schedule): add/rename/recolor buildings (12-color light palette), rename/move venues, merge duplicates; venues used by events can't be deleted
- [x] Export to Excel (admin, officer): one year of the Schedule laid out like the EMD's sheet (building colors, gridlines, cancelled struck through)
- [x] Automatic daily backups (database + uploaded documents, first use each day, kept 14 per database; `BACKUP_PATH` can point to a USB drive); `php artisan backup:run`, `backup:list`, `backup:restore`; named snapshots (`backup:run --name=...`) are never deleted automatically
- [x] One-time import of the EMD's schedule spreadsheet: `php artisan schedule:import <file> --dry-run` reads the hand-typed sheet and lists rows to review; safe to re-run
- [x] Security updates: Composer 44 advisories → 0 (Laravel 13.7 → 13.34), npm 11 vulnerabilities → 0 (incl. a Vite file-access bypass)
- [x] Home pages rebuilt around "what needs my attention?": admin/officer get meaningful stats, a Needs attention list (Critical/At Risk prepared events) and This week from the Schedule, every row opens the event; staff Home shows only open tasks (clickable) and clickable events; quick-action cards removed (they duplicated the sidebar; "Reports" led nowhere)
- [x] Text cleanup for the schedule (`php artisan schedule:tidy --dry-run`): consistent title capitalization that keeps acronyms, brand names and Filipino particles; known typos; spacing; rooms ("rm201" → "Room 201"); remarks. Also applied automatically by the importer
- [x] Everyone in the office can be assigned tasks, whatever their role (active accounts only), and everyone can see and open every event; roles still decide who edits (admin: event details, officers: preparation, staff: their own tasks)
- [x] My Tasks for admins and officers too (menu item, plus "My open tasks" on Home)
- [x] An event's People list is automatic (everyone with a task on it), replacing the manual Assigned Staff picker; a staff member's "My Events" are the events where they have a task
- [x] Readiness rules refined: progress is judged only as the event gets close (At Risk within 14 days if under 70% done; Critical within 7 days if under 40% done or most open tasks have no owner, or within 2 days with work left), and an overdue task makes an event Critical at any time. A new event planned weeks ahead no longer shows Critical just because work hasn't started. Each label now says why ("1 task is overdue", "60% done, 14 days to go") in the event panel, on Home and in the PDF report
- [x] Task form notes when a due date falls after the event (tasks lock once the event is over)
- [x] Budget removed everywhere (the EMD doesn't track budgets): database column, form, validation, event panel, PDF, demo data, docs
- [x] Event status lifecycle: Upcoming → Ongoing → Completed automatically by date and time (ongoing from the start time on the first day to the end time on the last day; completed, and its tasks locked, once it ends); Cancelled by hand and reversible. One badge rule on every page (`EventBadges`)
- [x] Rescheduling: when the start date or time changes, the form asks "moved or a correction?"; a moved event remembers where it was first scheduled ("Rescheduled from Fri, Oct 3") on the Schedule, event panel, Home, PDF and Excel export
- [x] Cancelled events stay visible (struck through on the Schedule and Home); their tasks are on hold (tagged in My Tasks, not counted, no new tasks)
- [x] Internal / External type on every event (client requirement): chosen in the form, its own Type column on the Schedule (External stands out), in the event panel, PDF, Excel export and Schedule search
- [x] Analytics rebuilt around calendar periods (week, month, year, all time): every event's status (upcoming, ongoing, completed, cancelled, rescheduled), internal vs external, busiest venues; the readiness section kept, and its urgent list now opens the event
- [x] Importer reads columns by their headers (an optional TYPE column works) and turns the sheet's reschedule pairs ("Resched to June 9" + the June 9 row) into one rescheduled event; unclear cases go to the review list
- [x] Code checker (ESLint) clean, 13 → 0 problems: dialogs mount fresh on each opening (no flash of the previous values), pages load without an extra render, context hooks and the readiness colors moved into plain `.js` files
- [x] Building colors: 12 → 24 (Google Sheets' two lightest rows, the colors the EMD's sheet uses), each checked by a test to keep the Schedule's text and notes readable (4.5:1 contrast or better); the picker marks colors other buildings already use and starts new buildings on a free one. Small notes on colored Schedule rows are now darker so they stay readable on every color
- [x] Venues page keeps its original look (one colored card per building) with small fixes: "+ Add building" / "+ Add venue" and "Save changes" labels, readable text on dark building colors, a plain gray Delete (not faded red) for venues in use with the reason on the page, a visible error when saving fails, and an empty state
- [x] "Overlap" and "External" labels use the same pill style as the status badges (sentence case, no icon) instead of outlined capitals
- [x] Double-booking warning (`VenueClashes`): same venue and room (or the whole venue), overlapping days and times (no time = all day; cancelled and free-text places don't count). The event form warns live while the venue, date and time are chosen (plus a note by the Save button), the event panel shows the clash to everyone, and the Schedule marks upcoming clashes "Overlap" (with the names on hover, and searchable). A warning, not a block: some overlaps are on purpose. The EMD's real 2026 data has 13 clashing pairs, 9 of them upcoming
- [x] 70 new tests (101 total)
- [x] Pre-defense audit fixes (2026-10-07):
  - Login limit counts each account on each device (10 tries a minute), so one person's typos no longer lock the whole room out; a plain "Too many login attempts" message
  - 10 MB uploads really work: `php artisan serve` (so both launchers too) now starts PHP with room for them, where PHP's own limit was 2 MB. Files that are too big or the wrong type get a plain message, and big files are caught in the browser before uploading
  - Debug output off (`APP_DEBUG=false`, now also the default in `.env.example`); something deleted in another window gives "This item no longer exists..." instead of a developer message
  - Every page explains a failed load ("Can't reach the EMD Tracker server" or "Something went wrong") with a Try again button, instead of loading forever or showing an empty schedule. A page that crashes shows a message with the menu still working, instead of a blank screen (Analytics did this)
  - Documents: only the admin deletes them (officers still upload); deleting an event also deletes its files
  - Changing your password signs out your other devices; an admin giving someone a new password signs them out
  - Admin Home shows when the last backup was made, or a warning if the automatic backup is failing
  - Launchers apply database changes on start (`php artisan app:update-database`, which saves a backup first); `start.bat` finds Laragon's PHP itself and checks for PHP 8.3+; the Mac launcher no longer prints a blank WiFi address
  - Events list: upcoming events first, past ones behind "Show past events"
  - Home's "This week" is now "Next 7 days" (Analytics' "This Week" is Sunday to Saturday); full-name greeting; plurals on the Staff page; neutral login placeholder
  - Escape closes the top panel or dialog; form labels are linked to their fields; faint gray text darkened
  - Tests no longer write errors into the real log; npm advisory fixed (0 left); Pint clean
  - Real data: removed 3 sample events, 7 sample tasks and the "Sample" building (snapshot first: `before-sample-cleanup`)
- [x] 9 new tests (110 total)
- [x] UI polish after a design review (2026-10-08). The look stays simple; these are consistency fixes:
  - One name per action: "+ Add event", then **Add event**, then "Event added" (same for tasks and accounts); "Download report"; "Log out"; the Staff page is now **Accounts** (the old address still works)
  - Sentence case everywhere and no all-caps labels, except the Schedule's column headers, which copy the EMD's sheet; priorities read "High priority"
  - Home opens with one summary sentence instead of four number cards, and Needs attention gets the widest column (Staff Home too)
  - Calendar marks today with a green circle, since yellow means At Risk; Overlap is violet so it can't be mistaken for At Risk
  - Font: Apple devices keep their San Francisco font (the original look); Windows and Android use Inter, its closest free match, bundled with the app so it works without internet. Apple's license doesn't allow San Francisco on other devices. (Atkinson Hyperlegible Next was tried first; the team preferred the original look)
  - Consistent corner rounding (panels, buttons, badges) and no repeated card shadows; motion turns off for people who ask their device for less of it
  - Paper screenshots retaken; paper reference, tables and overview updated to the new labels
- [x] Consultation feedback (2026-10-19), shown as before/after screenshots and approved first:
  - Remarks: the Schedule shows at most 2 lines (full text on hover and in the event panel); the form allows up to 255 characters, with a counter (was 2,000; the longest real remark is 39)
  - Type column: every row gets a pill, Internal in white and External in orange (a color no status uses); building colors unchanged
  - Type filter (All / Internal / External) next to the year tabs; sortable column headers left out on purpose, since sorting would break the month groups
  - Export menu instead of "Export to Excel": Excel (.xlsx, the default) or CSV (.csv, UTF-8 so "ñ" shows in Excel). The file has only the rows on screen when the type filter or search is in use; its name and the Excel title say so
  - Paper: Schedule screenshots (06–10, 15), the admin wireframe, the site maps, the class diagram, the API table, the data dictionary and the Module 8 code updated
- [x] 2 new tests (112 total)

### Next up

**Waiting on group mates**
- [x] Bacena: remove unused files and fix a seeder comment
- [x] Sy: Mac launcher (`start.command`, double-click to start), Mac setup steps, and the `.env.example` database fix
- [x] Dropped the unused `event_staff` table, the `Event::staff()` relation, and the seeder lines that filled it. Restoring an older backup now also updates it to the current database structure

**Accounts, before the EMD uses it for real**
- [ ] Create the real members' accounts (names and roles from the client), with at least two administrators (the office head and a backup), since only an admin can reset passwords
- [ ] Log in as the real admin and deactivate the 10 demo accounts (all use `password123`, including `admin@emd.test`)
- [ ] Optional: a terminal command to reset a password, in case every admin is locked out

**Docs (group mates)**
- [x] README: the demo reset now uses a separate demo database (it used to wipe the real schedule); added update steps and `migrate:fresh` warnings; features, roles, launchers and tests brought up to date
- [ ] docs/OVERVIEW.md: demo data is now 38 events (not 5); only the admin deletes documents
- [x] docs/paper/CAPSTONE_PAPER_REFERENCE.md rewritten for the Capstone 2 paper: organized by chapter, with what changed since Capstone 1, the data dictionary, the rules behind readiness, statuses and overlaps, test and audit results, evaluation options (SUS or ISO/IEC 25010), panel questions, and rules for using AI without inventing facts or citations. Figures in `docs/paper/screenshots/` (26 in role folders, demo data only) and `docs/paper/diagrams/` (8: six from the document's Mermaid code, the use case and context diagrams as SVG files), with ready-made descriptions in `Diagram_Descriptions.md` and `Screenshot_Descriptions.md`; copy-ready tables in `docs/paper/tables/` (data dictionary, compatibility, risk assessment, user journey map)

**Capstone 2 paper**
- [x] Chapter 3 and appendix figures reviewed against the code (2026-10-09): use case diagram redrawn in UML notation; context diagram, login sequence, status lifecycle, ERD and overlap flowchart corrected; screenshots retaken as 26 in role folders (added login error, change password, cancelled event, add account, Officer's Home, documents, staff's My events and view-only panel, Excel export); descriptions written for each figure
- [x] User journey maps redone as visual maps (2026-10-10): the current spreadsheet process (As-Is, from the documented problems) plus one map per role with EMD Tracker (To-Be), each with a feelings curve and honest pain points; the Word tables carry the same content
- [x] Every Capstone 1 figure and appendix redone for Capstone 2 (2026-10-10): prototyping model, network topology, DFD level 1, class diagram, two more sequence diagrams, Gantt chart, system flowcharts, site maps and wireframes for each role, API endpoint table (checked against the route list), database schema SQL (tested on an empty database), source code of the system's 10 key modules in the Capstone 1 layout (copied from the files, checked line by line); descriptions in Diagram_Descriptions.md and Table_Descriptions.md. SDLC settled as the Prototyping Model, as in Capstone 1
- [ ] Settle the open items in Appendix I of the paper reference with the adviser (title, section, how to count the features, SDLC model, survey format and respondents)
- [ ] Split the chapters among the team; everyone works from the paper reference (Part A plus their chapter's part)
- [ ] Type the November 20 answers into `docs/paper/chapter-4/evaluation-scoring.xlsx` (set up for the three respondents), fill in G.8 and Tables 4.6–4.8, then finalize the conclusions

**Capstone 2 defense (date to be announced; it moved past the first week of November. On the MacBook, with the EMD's shared data)**
- [ ] Mark 3–4 real upcoming events "EMD prepares" and add their real tasks, with owners and due dates. Tanging Pagtitipon and Medical Technology Enhancement Program are already marked but have no tasks since the sample-task cleanup
- [ ] Data fixes are left to the EMD after the install (they'll bring their latest sheet): which events are external, odd imported times (e.g. "Recognition/Dry Run" at 1:30 AM), the 11 old "Resched/Moved" rows (the importer merges these), the 13 same-venue overlaps, department synonyms like "CON" / "College of Nursing"

**Features (check with the adviser first)**
- [x] Venue double-booking warning: warn (not block) when an event overlaps another booking in the same venue and room, and mark clashes on the Schedule
- [x] Professor: more than 4 features are allowed if they fit the system and the client's needs
- [ ] Still open (the survey format is settled: a usability test, the SUS and ISO/IEC 25010): email notifications (the client asked; needs internet access and a sending account); whether comments/tagging and an audit trail belong in Capstone 2 or future work

**Office install (planned 2026-10-09; not needed for now: since 2026-11-16 the EMD tests on the online version instead of its laptop)**
- How it works: install on one laptop only (the server: database, documents, backups). Other laptops and phones open it in a browser and install nothing. Data is shared through the one database, but other screens show a change only when their page loads (no live push). The server laptop must stay on and awake. It works only on the same network, by design
- [ ] Wi-Fi test: in the EMD office on the university Wi-Fi, run `start.command` on the MacBook and open the printed address on a phone on the same Wi-Fi. If it loads, use the university Wi-Fi and ask IT for a fixed address for the laptop. If it's blocked (client isolation), get a small Wi-Fi router for the office; otherwise use it only on the server laptop. Cloud hosting or tunnels break the LAN-only rule
- [x] "Office mode" (2026-10-19), so the EMD never opens a terminal (`office/`):
  - `npm run build` puts the React app in `backend/public/app`, and Laravel serves it for every page address, so the laptop needs no Node.js and runs one server
  - The server is PHP's built-in web server on port 8000 (`run-server.bat`, hidden), with Laragon only for PHP and MySQL
  - `EMD Tracker.vbs` starts Laragon's MySQL and the server if needed, then opens the browser; a desktop icon runs it, and so does Windows at startup
  - `Setup EMD Tracker.bat`: checks PHP and its modules, creates `.env` (production, debug off), prepares the database, loads a data backup once, makes the shortcuts, adds a firewall rule for port 8000 when run as administrator
  - `make-usb-copy.command` (Mac) makes the folder for the USB drive (64 MB, with `--with-data` for a backup of the Mac's data)
  - Rehearsed on the Mac with the copy: new database, data restored (330 events), every page address, exports, a 9.5 MB upload, the PDF report, the daily backup, and access from the network address. **The .bat and .vbs files haven't run on Windows yet**
- [ ] Install day: follow `office/INSTALL.md` (Laragon, copy, setup, real accounts in place of the demo ones, phone test, restart test, laptop power settings, a named backup)
- [ ] Optional: auto-refresh on Home and the event panel (every minute and when the tab is opened again), so other screens catch up without pressing refresh
- [ ] One-page guide for the EMD: how to open it, the address for other devices, keep the laptop on and plugged in, the USB backup, who to contact (group-mate task)

**Pilot and user testing (done)**
- [x] Pilot on the temporary online version instead of the laptop install: set up 2026-10-21, EMD used it 2026-10-22 to 24
- [x] User evaluation 2026-11-20: three users, one per role. The Administrator and Officer used the MacBook with the demo data; the Staff member used a phone with the online version and a practice account (removed 2026-11-24)
- [ ] **Online version: Aiven's free MySQL is powered off and deleted on 2026-12-21.** Decide before then: move the database (TiDB Cloud's free plan is MySQL-compatible and wakes up by itself) or let the online version end

---

## Notes & Decisions Log
- 2026-05-16: Project initialized. Briefing locked. Color palette: NEU green + muted gold (gold as accent only).
- 2026-05-16: Groupmate suggested Audit Trail (activity log). Deferred — briefing's "exactly 4 features" rule makes adding a 5th risky. Worth revisiting post-defense as a future enhancement or asking adviser if it can count as admin tooling.
- 2026-05-16: Post-completion polish: NEU logo integrated (top bar, login, PDF), date/time display added to all dashboards, copyright footer, StaffManagementPage built (admin user CRUD), ChangePasswordDialog + user menu dropdown.
- 2026-05-16: School year settings UI skipped — not in briefing, not visible to panel, settings rows sit unused but harmless.
- 2026-05-16: Fixed my-tasks endpoint not loading assignee relation (showed "Unassigned" incorrectly on Staff My Tasks page).
- 2026-05-16: Added historical record protection — completed events lock their tasks for staff/officer; admin-only override with explicit confirmation on status changes. Enforced backend (403) + frontend (disabled UI). Strengthens data integrity story for defense.
- 2026-09-28: Capstone 2 kickoff review found access-control gaps, a classifier edge case (fully done events within 2 days showed Critical), and UTC timezone drift. Fixed in Phase 9 with tests. Previously uploaded files in `storage/app/public/documents` are no longer read; reset with `php artisan migrate:fresh --seed` or re-upload.
- 2026-10-02: Client clarified the office is the Events Management Office (EMO), not a department. Renamed everything: app to EMO Tracker, office name, demo accounts to `@emo.test`, database to `emo_tracker`, repo to `EMO-Tracker`. `start.bat` now uses its own folder instead of a hard-coded path.
- 2026-10-02: Client showed their schedule sheet (Google Sheets, one tab per year, colored by building). Built the Schedule page around it. Team decisions: event details are admin-only (officers prepare); a per-event "EMO prepares this event" switch decides readiness tracking, since most of the ~50 monthly bookings need no preparation. Venues are a managed list the EMO can grow, not free text (the sheet had 80 spellings for ~25 places). Real sheet data stays off the repo.
- 2026-10-02: Decided not to support admin-defined columns for now: the client's sheet used the same 7 columns for all 330 rows. Revisit only if user testing shows a need. Old years are kept (moved into a dropdown), never cleared; a year-end Excel export is the planned way to "close" a year.
- 2026-10-02: Imported the client's real 2026 schedule (329 events) into the local database for the client demo, replacing the fake demo events (demo accounts kept). Snapshots: `demo-data-before-import` and `real-data-fresh-import` (restore with `php artisan backup:restore <name>`). Real data stays out of the repo.
- 2026-10-02: Cleaned the imported schedule text (221 values: capitalization, typos like "Assestment" → "Assessment", room numbers, remarks; "HINDI NA PO TULOY ITO" → cancelled). Department synonyms (e.g. "CON" vs "College of Nursing") left as-is pending the client. New reset point: `php artisan backup:restore real-data-clean`.
- 2026-10-02: The EMO has about 5–10 members and all of them handle events, so the staff-only assignment rules were dropped: anyone can own a task, everyone sees every event, and an event's People are its task owners. Kept one owner per task (clear accountability); multi-person tasks wait for user testing. The old `event_staff` table is no longer read; drop it once the demo seeder stops filling it.
- 2026-10-02: Refined the readiness rules after an event 14 days away with one task in progress showed Critical (0% done is under 40%). Old rules: Critical if under 40% done, 2 days or less away, or most tasks unassigned; At Risk if under 70% done, 6 days or less away, or any task unassigned, however far away the event was. New rules: Critical if a task is overdue, or 2 days or less away with work left, or 7 days or less away and under 40% done or most open tasks without an owner; At Risk if 14 days or less away and under 70% done, or an open task without an owner; done tasks no longer need an owner. The "do not revisit" decisions (priority order, 0 tasks = At Risk, all done = On Track, past = Completed) are unchanged. Docs update handed to Jean (`4-Jean-docs.md`); the paper needs the same wording.
- 2026-10-06: Dropped the `event_staff` table (an event's People are its task owners). Snapshot taken first: `php artisan backup:restore before-drop-event-staff`. `backup:restore` now runs migrations after restoring, so older snapshots come back in the current structure.
- 2026-10-06: Client feedback: remove budget; know whether an event is cancelled, ongoing or rescheduled; classify every event Internal or External, visible on the Schedule; analytics on event statuses. Professor allowed more than 4 features. Decisions: only upcoming/completed/cancelled are stored and "ongoing" is computed, so everything listing events that aren't over keeps including ongoing ones; completion (and the task lock) moved from midnight to the event's end time; "Rescheduled" is a mark on an event that moved (it keeps its tasks, documents and readiness) rather than a status or a second row like the EMO's sheet. Existing events default to Internal until the EMO marks the external ones. Snapshot before the migration: `before-status-and-type`. The current real data still has the sheet's old-date reschedule rows; the final import will merge them.
- 2026-10-07: Pre-defense audit, then fixes (listed in Phase 10). Decisions: the Capstone 2 defense runs on the MacBook with the EMO's shared data (not confidential; the EMO gives its latest data at install time), and daily use is on the EMO's Windows laptop. Documents are records: officers upload, only the admin deletes. The repo is public, so `password123` is public too; acceptable while only demo and shared data are used, but the real accounts replace the demo ones before the EMO uses it. Data fixes (external events, odd times, old reschedule rows) are left to the EMO after the install. Snapshot before removing the sample leftovers: `php artisan backup:restore before-sample-cleanup`.
- 2026-10-09: Chapter 3 and appendix figure review. Fixes found through the screenshots: the PDF report's "Event Report" label printed in a serif font (DejaVu Sans has no 600 weight; now bold), a section heading could be left alone at the bottom of a PDF page (headings now stay with their content), the sidebar's top link hid under the header at the bottom of long pages (the footer now sits in the content column), and the demo data showed officers creating events, which only the admin can do (the seeder now uses the admin). Diagrams: the ERD and lifecycle use Mermaid's ELK layout so no label hides behind a table; the use case and context diagrams are hand-drawn SVGs because Mermaid has no UML use case notation.
- 2026-10-19: Office mode runs on PHP's built-in web server (port 8000) rather than Laragon's Apache, as first planned. The built-in server is what the launchers already use and what was tested; Apache would need settings (document root, upload limits, rewrite rules) that couldn't be checked on Windows before the install. One request at a time is enough for a small office. Laragon still provides PHP and MySQL.
- 2026-11-14: The EMO asked about a pencil-booking feature (building admins add tentative venue holds that the EMO confirms), then decided they don't need it because it would complicate things. Not built; nothing in the system or the paper changes. Pencil bookings stay a note in an event's Remarks, as in the EMO's sheet.
- 2026-11-14: The EMO asked for date and venue filtering on the Schedule (they didn't want to scroll to reach a month) and for "Busiest venues" on Analytics to say "Most active venues". Added a Month and a Venue dropdown next to the type filter, styled like "Past years" (green when chosen); the Schedule still opens on the whole year, like their sheet. An event shows in every month it runs in; "Other / not listed" finds places typed in. The export follows all the filters. Considered and rejected: a "Filters" button (hides the filters) and Excel-style column-header filters (phones have no headers). 113 tests, 556 checks.
- 2026-11-16: The Accounts page counted deactivated accounts in its role totals (online: "12 total" while the Active list showed 3). The header now counts active accounts by role and shows deactivated ones separately; it reads as before when all accounts are active. Also: the EMO's laptop is out of the picture for now, since the EMO tests on the online version.
- 2026-11-19: The group revised the evaluation forms (all-positive SUS after the adviser's feedback; usability tasks 2, 4 and 5 use the "CAS Seminar"; four ISO statements reworded); the scoring sheet's SUS formula was changed to 2.5 × (sum − 10). The Officer's Export menu ran off the right edge of the screen; it now opens to the left when there's no room.
- 2026-11-20: The EMO answered the usability test, SUS and ISO/IEC 25010 forms (three users, one per role). In task 2 on the MacBook, Safari's time box showed gray placeholder digits and said "Invalid value" when the time was typed.
- 2026-11-24: The event form's time boxes are now text boxes that read typed times ("1:00 PM", "1pm", "13:00"); a 1-to-12 time without AM or PM is refused, so it can't be saved as morning by mistake. Every password box got a show/hide eye (Edge's own eye hidden). Screenshots 01, 02, 03, 07, 08, 13 and 29 retaken. Online practice data removed, the MacBook switched back to the real data, and the scoring sheet set to the three respondents. Appendix D's code was re-pasted from a clean Word copy (Google Docs had turned text between two "$" signs into math).
- 2026-12-01: Guides brought up to date for the finished evaluation; tests run again (113 tests, 556 checks, all pass).
- 2026-12-01: The EMO confirmed its structure: seven people (the Director, the Ministrong Tagasubaybay, two Staff members, three Sound Operators); only the first four use the system. Figure G.1 redrawn (positions only, no names, since the repo is public), the descriptions and the paper reference updated, and the guide lists the exact office-size and position fixes. The paper no longer ties positions to system roles: which person gets which role is the EMO's choice.
- 2026-12-01: Package updates after new security notices published in November (14 Composer, 3 npm; none affected how EMO Tracker runs): Laravel 13.34 → 13.44, Symfony 7.4 fixes, React 19.3 and the other packages within their allowed versions. After: 0 Composer advisories, 0 npm vulnerabilities, 113 tests / 556 checks pass, Pint and ESLint clean, build OK; every page clicked through for each role on desktop and phone sizes, plus the Excel and CSV exports, the PDF report, an upload and the typed-time box. Deployed to the online version. Defense decision: the defense runs on localhost (the MacBook); the online version is only for the EMO to test quickly.
- 2026-12-08: Code audit fixes. `backup:restore` now saves the current data first as a `before-restore-...` snapshot (if that fails, it asks before going on). Downloaded files keep names with letters like "ñ" (they were saved as "Nino.pdf; filename*=..."). Removed Laravel's unused starter files from `backend/` (its own small frontend, welcome page, README, changelog, StyleCI file, the `inspire` command, the `setup` and `dev` Composer scripts) and its four GitHub workflow files, which GitHub never ran because they sat in `backend/.github`. 113 tests / 556 checks pass, Pint and ESLint clean, build OK.
- 2026-12-19: The Capstone 2 defense is done; the panel requires major revisions, to be presented in the first week of January. The defended version is the tag `capstone-2-defense`; the work happens on the `revisions` branch, following `docs/revisions/build-plan.md`. Quick items done: the app is now **EMD Tracker** (the panel's choice; the office keeps its full name, and labels say "the office"); the Schedule has only a year dropdown and "Search" above it, and every column header opens its own filter; the export takes the rows on screen. Fixes: file names with a semicolon, a restore that could delete the old backup it was restoring, a forced restore that went on without a safety copy, and a test that failed every December 18 to 31. 115 tests pass.
- 2026-12-19: Everything says EMD now, the office name, accounts and databases included (the panel's choice): `emo_tracker` became `emd_tracker`, and the old Capstone 1 database became `emd_tracker_capstone1`. One dropdown and one confirm window replace the browser's own on every page. Online booking, first part (B1 to B3 of the build plan): a managed Departments list, a Department role that can only open a short version of the Schedule, the EMD's events, tasks and files closed to other departments on the server, and overlapping bookings refused everywhere (adding, moving, restoring, merging venues, importing). Eight saves for one slot at the same moment: only one gets it. 129 tests pass.
- 2026-12-19: Online booking finished (B4 to B11 of the build plan). Departments get a Home with their bookings and a "Book a venue" page with a calendar of taken days; a booking is penciled in until an Admin or Officer approves it on the new Bookings page. A taken slot offers a waitlist that moves up by itself when a slot is freed (declined, cancelled, moved, deleted or expired), and the EMD can give the slot to someone else in line. Approved events can be backed out of (with a reason) or asked to move, and keep their old slot until the EMD agrees. Pencil bookings show dashed on the Schedule; other departments see who holds a slot but not what for. Emails are written but stay in the log until the app is online. Venues and Departments are now under one Manage menu on the Schedule, a missing department can be added inside the forms, and our own calendar replaces the browser's date fields. Checked with many people booking, approving and cancelling at the same moment: one slot always has one holder. 159 tests pass.
- 2026-12-19: Declining a booking and backing out of an event now offer the usual reasons in a dropdown, with "Other" for typing one, so the same answer isn't typed again and again. Design drafted for going online and forgot password (`docs/revisions/going-online-design.md`).
- 2026-12-19: Confirmations, as the panel asked: logging out, adding, changing, cancelling, restoring and deleting events, sending, changing and answering bookings, adding, changing and reactivating accounts, changing your own password, and merging venues or departments. Each one shows what it's about (name, date, time, venue). Closing a form with something typed in it asks before losing it; a click outside used to throw it away. **Forgot password** (from the approved going-online design): a link by email that works once for 60 minutes, the same answer whether or not the email has an account, every device signed out after the change, and an email saying so. The token stays out of server logs. `php artisan app:reset-password` makes a link when nobody can log in, and Accounts suggests a second Administrator while there's only one. Demo addresses (`@emd.test`) are never emailed. 172 tests pass.
- 2026-12-19: The Venues page matches the other pages: a small color square beside each building's name instead of a full colored bar, and Delete only on venues that can be deleted. On Accounts, a department's short name sits beside its role, so every row has the same height, and the role filter no longer runs off a phone's screen.
- 2026-12-19: The Events calendar keeps the month you're on when the events are loaded again (it used to jump back to today after adding a task or switching to All events). It's also calmer and clearer: the light colors of the badges instead of solid bars, a legend made of the badges themselves, names on two lines on quiet days, only the weeks a month needs, and the "+2 more" list in the app's own style.
- 2026-12-19: Tested on TiDB 8.5.3, the database planned for the online version (details in `docs/revisions/going-online-design.md`). The overlap rule holds with many people saving at once through two database servers, and our backups move the data both ways unchanged. Fixed: the waitlist follows the time people joined instead of their ids, which aren't in order on TiDB, and a backup can be restored into an empty database. 174 tests pass on SQLite (the usual way), MySQL and TiDB.
- 2026-12-20: The parts the online version needs (step 3 of the going-online design): uploaded files and nightly backups in a private cloud storage, downloads through links that stop working after five minutes, emails sent before the page answers, a limit on bookings per minute, browser protection rules, and `app:check-online`, which refuses to go online with a demo password, a fake email, open files or missing settings. 33 package updates after December's security notices (Laravel 13.44 to 13.48): 40 notices before, 0 after. On a computer everything works as before. 188 tests pass.
- 2026-12-21: **Online**, with sample data, at https://emd-tracker-neu.vercel.app: Vercel for the website, TiDB Cloud for the database, Backblaze for files and backups, Gmail for emails, all owned by the project's own Gmail account. `deploy.command` puts a new version online safely. Sample accounts get addresses in the project's inbox and a password typed when the data is loaded, never the public demo password. Fixed on the way: Vercel used this computer's list of add-ons, which broke every page. Tested live with every role. 190 tests pass.
- 2026-12-21: **Add to Google Calendar** (from the panel's list): a link in the event panel and on a department's approved bookings opens Google Calendar with the event filled in. No Google sign-in in the system, no key, nothing to pay. Several days repeat the same hours each day; no time means all day. The copy in Google doesn't follow later changes (the "Moved" email does); a calendar feed that updates itself can come later if there's time. The domain isn't needed: the panel asked for a website every department can reach, and it is one. README's old rules section now says what changed after the defense.
- 2026-12-22: **The assistant** (the panel's smart chatbot with RAG): a chat on every page that answers from the live schedule, as the person who asks. It finds events, free days and times, bookings, the EMD's own tasks, why an event is At Risk, and totals by venue, department and month. Tell it to book and it prepares a card; only the person's button sends it. The server refuses a card with an event name the person never typed. Google Gemini's free plan: the older 3.1 Flash-Lite answers first (1.9 seconds on average against 6.8), and the newer one takes over when it's busy, stuck or, on May 7, 2027, ended. Tried with the real service in English and Filipino with every role and compared with the database; what it got wrong was fixed and asked again. 229 tests pass. Before the real schedule goes online: the EMD's agreement, or a paid plan.
- 2026-12-22: **Analytics** (from the panel's list; design in `docs/revisions/analytics-design.md`): bookings per venue and per department for each year, the busiest months and days of the week, and online bookings with the average time to answer. A year dropdown replaces the old periods. Departments were typed by hand in many ways, so `DepartmentNames` joins the spellings, the Admin can add more in "Also written as", and names that aren't on the list are counted and shown. The assistant's totals and Manage departments count the same way. The sample data has a year and a half of made-up events now, and no overlap on purpose anymore. Checked against separate counts in the database. 241 tests pass.
- 2026-12-22: **Full audit** before the presentation: every address tried as every role, strange input, simultaneous saves, every page on desktop and phone, a backup restored, and the live website. Nothing serious was found; ten small things were fixed. A short server problem no longer signs people out. A name typed as a formula or a link stays plain text in the Excel and CSV files and in the emails. The assistant says which dates a total covers and counts the way Analytics does: all years unless a year is named. The Admin's Home warns when the nightly backup stops. Merging a venue while someone saves an event there no longer fails. Reports are about 0.3 MB instead of 1.5 MB. PHP on Vercel moved from 8.3.8 to 8.4.27. Unused code and one package removed, and `docs/OVERVIEW.md` rewritten for the online version. 250 tests.
- 2026-12-22: **Which departments booked a venue** (the panel asked for both together): on the Analytics page, clicking a venue opens its departments, with the same year columns. Offices that aren't on the department list are counted together as "Others", so nothing is left out. 251 tests.
- 2026-12-22: **Phone fixes**, found on an iPhone with Safari: the event, task, account and filter windows fit the part of the screen that shows, so Cancel and Add event are never cut off. The assistant stays in place above the keyboard. An account takes two lines instead of five. Home sums up the day in one short line instead of a paragraph. Text in form boxes is 16 px on phones, so an iPhone doesn't zoom in.
- 2026-12-23: **Fixes from the group's own testing** of the live site. The real problem: rooms were compared as typed text, so "rm 101" and "101" could both be booked. They're now compared by their numbers, ranges included ("Rooms 504-507" has Room 505 in it), everywhere an event or booking is saved. Places without a number still have to be typed the same, until the EMD has a list of rooms. Clearer now: what holds a slot on the waitlist and whether it's approved, what to do when an event ends after midnight, and the totals on Analytics (Total and Internal have their own numbers, and a note says when Total counts years that aren't shown). "Free at that time" no longer shows for times that can't be booked. The EMD can decline someone on the waitlist. Kept on purpose: the waitlist stays after an approval, so the next department gets the slot if the first one backs out. 273 tests.
- 2026-12-23: **What's nearby, before approving.** NEU has hundreds of rooms, so a full list of them isn't planned and the system doesn't try to catch every way to type one. It refuses the clear clashes, and the EMD checks the rest: when approving a booking, the window lists what else is booked in the same building at that time ("lobby" next to "lobby area", or SOM MPH next to SOM Building Room 504). It informs and never blocks. 274 tests.
- 2026-12-23: **Answered bookings, all of them.** The Answered tab stopped at the 200 newest without saying so, and older declined, cancelled and expired bookings couldn't be opened anywhere. It now shows the 20 newest, by the date they were answered, and "Show older" adds 20 more, back to the first one. On a phone, typing a start time in the event form no longer pushes its box below the end time. 275 tests.
- 2026-12-23: **Chatbot, a second round of tests** with the real AI on sample data. Five wrong answers, all fixed: it said no bookings were declined (it had searched the schedule, where they never are), it counted only the 20 newest answered bookings of a department, it said no events overlap without looking, it told staff that Officers can add events, and it once gave the wrong day of the week for an empty date. The lookups now give the totals, the overlaps and the days themselves, so the AI doesn't have to guess. 278 tests.
- 2026-12-25: **Finishing touches** before the paper, after going through every page again at five screen sizes, in Chrome and in Safari's engine, with an accessibility checker, the keyboard only, and 2,419 requests with strange input. **Schedule:** it opens at today instead of January, the column headers stay in view, tablets get cards, and rows open with the keyboard. **Accounts** was unreadable on tablets (names, roles and buttons on top of each other). **Assistant:** "Which events need attention?" now finds every At Risk and Critical event (it missed them in two of three tries), a stuck AI model no longer makes every question wait 12 seconds, and a slow answer says so, and a damaged one is asked for again. The system now also counts the busiest month and day and gives the dates of "this week" and "next month" itself, a year alone ("2026") is searched as a year, and what the AI says before a second lookup is no longer lost, and it's told that another department's booking is private, after it once made up a name for one. **Windows** keep the Tab key inside and give the focus back when they close. **Speed:** the first download is 152 KB instead of 333 KB (the calendar and the charts load when they're opened), browsers keep the app's files between visits, and a page left open during an update reloads itself. **Strange input** gets a clear message instead of "Server Error", such as a description of 70,000 letters or two people saving the same account at once. Also: page names on the browser's tabs, darker small text, whole department names on phones, and axios updated after a security notice (0 notices now). 289 tests.
