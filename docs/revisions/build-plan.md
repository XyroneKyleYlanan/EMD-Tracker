# Build plan: panel revisions

**Goal:** make every change the panel requires, starting with the quick items and then online booking.

**Design it follows:** [online-booking-design.md](online-booking-design.md) (approved December 19, 2026).

**Built with:** Laravel 13, React 19 + Vite, Tailwind, MySQL 8.4. Tests run with `php artisan test` in `backend`.

## Rules for every task

- Keep the current look: white cards, gray lines, NEU green for what's active. No new colors, no new libraries for the screens.
- New screens reuse the existing parts: `Select` for every dropdown, `Dialog`, `useConfirm` for "are you sure?", `RowButton`, `ReadinessBadge`, `LoadError` and toasts. Never the browser's own dropdown or pop-up.
- The server decides who can see or do something. Hiding a button is never the only check.
- Write the failing test first, then the code. `php artisan test`, `./vendor/bin/pint --test` and `npm run lint` pass before a task is done.
- The app is **EMD Tracker** and the office is the **Events Management Department (EMD)**, as the panel requires. Nothing says EMO.
- Work happens on the `revisions` branch. The defended version is the tag `capstone-2-defense`.

## Easy to miss

These aren't obvious from the design. Each has a test in the task shown.

1. An event that already overlaps is edited without changing its slot: it still saves (B3).
2. Filters leave no rows, then Export is clicked: it must not export the whole year (Q5).
3. A pencil booking is approved after its start time has passed: refused with a message (B5).
4. Two people answer the same booking at once: the second sees that it's already answered (B5).
5. The requester's account was deactivated: the office can still approve or decline (B5).

---

## Part 1: quick items

### Q1. Save the defended version
- [x] Tag `capstone-2-defense`, database snapshot `defended-version`, branch `revisions`.

### Q2. Small fixes from the December 19 review
Files: `frontend/src/lib/download.js`, `backend/app/Services/Backup.php`, `backend/routes/console.php`, `backend/tests/Feature/BackupTest.php`, `backend/tests/Feature/VenueManagementTest.php`
- [x] File names with a semicolon keep their whole name.
- [x] Saving a named snapshot no longer deletes old daily backups, so a restore can't delete the backup it's restoring.
- [x] `backup:restore --force` stops with an error when the safety copy can't be saved.
- [x] Tests for the three above that run on the server, and for undoing a wrong restore.
- [x] The venue color test no longer depends on today's date.

### Q3. Rename to EMD Tracker
Files: the screens in `frontend/src`, `frontend/index.html`, the PDF report, `.env.example`, `README.md`, `docs/`, `office/`, `start.bat`, `start.command`
- [x] Every place a user can see says EMD Tracker. Labels say EMD too, for example "EMD-prepared", and the sample accounts are `@emd.test`.
- [x] Exports are named `emd-schedule-2026.xlsx`.
- [x] The paper's files in `docs/paper` change later, with the paper.

### Q4. Search box
- [x] The placeholder is "Search".

### Q5. Schedule: filters in the column headers
Files: `frontend/src/pages/SchedulePage.jsx`, new `frontend/src/components/ColumnFilter.jsx`, new `frontend/src/lib/scheduleFilters.js`, `backend/app/Http/Controllers/Api/ScheduleController.php`, `backend/app/Services/ScheduleExport.php`, `backend/tests/Feature/ScheduleExportTest.php`
- [x] Above the sheet: a year dropdown and the search box, nothing else.
- [x] Every column header opens its own filter. More than one value can be ticked.
- [x] Phones show cards, not columns, so one filter button beside the search opens the same filters.
- [x] The page tells the server which rows are shown (`ids`), so the export always matches the screen. The old `type`, `month`, `venue` and `search` export options go away.

---

## Part 2: online booking

### B1. Departments and the Department role (done)
- Table `departments`: `name` (unique), `short_name`, `is_active`. New columns `users.department_id` and `events.department_id`, both optional. `users.role` gains `department`.
- `DepartmentController`: list for everyone signed in; add, rename, merge and hide for the Admin. A small page like Venues.
- The account form asks for a department when the role is Department, and requires it.
- Sample departments come from the seeder. Cleaning up the old spellings waits for the office's real data.
- Tests: only the Admin changes departments; a Department account without a department is refused; merging moves accounts and events.

### B2. Close the office-only pages (done)
- In `routes/api.php`, events, tasks, files, reports and My tasks move behind `role:admin,officer,staff`.
- `GET /schedule` gives Department accounts only: name, department, venue, dates, times, status.
- `AssignableMember` refuses Department accounts.
- Tests: a Department account gets 403 on each office address, and its schedule has no remarks, control numbers, readiness or emails.
- **This task is finished before any Department account is created.**

### B3. Refuse overlaps (done)
- New service `App\Services\VenueSlots`:
  - `reserve(?int $venueId, Closure $save): mixed` locks the venue's row in a transaction, then runs `$save`
  - `conflicts(Event $slot, ?int $ignoreEvent = null, ?int $ignoreBooking = null): Collection` uses the rules in `VenueClashes`
- Used when adding an event, changing its slot, restoring a cancelled one, merging venues and importing. An overlap returns 422 with the conflicting bookings.
- A typed place that matches a venue's name is refused: "Choose it from the venue list."
- The form's violet warning becomes a message that says the slot is taken, and Save is off until it's free.
- Tests: each path above; back-to-back is allowed; editing only the remarks of an overlapping event is allowed.

### B4. Book a venue (done)
- Table and model `bookings` as in the design. `Booking::asEvent(): Event` gives an unsaved event with the same slot, so the same overlap rules apply to both.
- `GET /availability?venue_id&date`, `GET /bookings`, `POST /bookings`, `POST /bookings/{booking}/cancel`.
- `POST /bookings` saves a pencil booking. If the slot is taken it returns 409 with who has it, and saves a waitlist entry only when `waitlist` is true.
- Limits: 5 pencil bookings and 5 waitlist entries per department. Start and end times required, in the future.
- Pencil bookings whose date has passed become expired, in the same step that completes past events.
- Tests: free slot, taken slot, waitlist order, limits, past dates, other departments' bookings are hidden.

### B5. Approve and decline (done)
- `POST /bookings/{booking}/approve` and `/decline` (a reason is required), for Admin and Officer.
- Approving creates the event in the same transaction and links it (`bookings.event_id`).
- Tests: the created event matches the booking; Staff and Department are refused; already answered returns 409; a start time that has passed is refused; the requester's account is deactivated.

### B6. Backing out and the waitlist (done)
- `App\Services\Waitlist::advance(int $venueId): Collection` goes through the line in order and turns every entry whose slot is free into a pencil booking. It runs inside the transaction that freed the slot.
- Runs after: an event is cancelled, deleted or moved; a booking is declined, cancelled or expired.
- `POST /bookings/{booking}/choose`: the office gives the slot to someone else in line; the one it replaces goes back to its place.
- Tests: the cases in the design's "Waitlist" and "Backing out" parts.

### B7. Ask for a change to an approved booking (done)
- `POST /bookings/{booking}/change` saves a pencil booking with `changes_event_id`. The old slot is kept until it's approved, then the same event moves and is marked Rescheduled.
- Tests: approved, declined, and a new slot that overlaps the event's own old slot.

### B8. Emails (done)
- One notification class per message in the design's table, sent after the response.
- Tests: the right person gets each one; a failed email is logged and the approval still stands.

### B9. Department screens (done)
- Home (My bookings), Book a venue, Schedule. Same layout and menu as the other roles.

### B10. Office screens (done)
- Bookings page (Waiting, Waitlist, Answered), "Waiting for approval" on Home, the waitlist in the event panel, and pencil bookings on the Schedule with a dashed border.

### B11. Final check of this part (done)
- Every page for all four roles at desktop and phone sizes, then a review of the whole change.

---

## Part 3: after booking

### Asking before acting (done)
The panel asked for confirmations. The system asks first when an action changes the Schedule or a booking, changes who can log in, can't be undone, or would lose what was typed. It doesn't ask for searching, filters, exports or a task's status, because a question on every click is one nobody reads.

Each gets its own short design first: [going online and forgot password](going-online-design.md), [the chatbot](chatbot-design.md), [analytics](analytics-design.md), Google Calendar. Then a full audit, and the paper last.
