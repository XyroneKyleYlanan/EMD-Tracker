# Online booking: design

Date: December 19, 2026. Status: **approved and built**.

## Why

The panel requires the system to be university-wide. Today a department has to contact the events office to book a venue, and the office types the event in. The panel wants departments to book on the website themselves, and the office to see each booking and approve it. The panel also requires that bookings never overlap.

## Goals

- A department can see free times and book a venue without contacting the office.
- The office approves or declines every booking.
- Two bookings can never hold the same venue and time.
- When a department backs out, the office and the next department in line know right away.

## Not included

- Signing up on your own. The Admin creates every account.
- Automatic priority between departments. The office decides.
- Repeating bookings, equipment booking, SMS, payments.

## What would make this a failure

- A department can see the office's tasks, files or staff emails.
- A freed slot goes to whoever is online first instead of the department that waited.
- An email problem stops a booking from being saved or approved.

## Approaches considered

| Approach | Good | Bad |
|---|---|---|
| **A. Separate `bookings` table (chosen)** | Events, analytics, readiness, exports and current tests don't change. Keeps the history of requests, waitlists and back-outs. | The overlap check looks in two tables. |
| B. A "pencil" status inside `events` | One table; the overlap check stays as it is. | Every query on events must skip unapproved ones. One miss gives wrong numbers. |

## Roles

Admin, Officer and Staff stay. **Department** is new.

| | Admin | Officer | Staff | Department |
|---|---|---|---|---|
| See the schedule and free times | Yes | Yes | Yes | Yes (short version) |
| Book, join a waitlist, cancel own bookings | No | No | No | Yes |
| See all bookings and waitlists | Yes | Yes | Yes | Own only |
| Approve, decline, choose from the waitlist | Yes | Yes | No | No |
| Add and edit events directly | Yes | No | No | No |
| Tasks, files, reports, readiness | Yes | Yes | Own tasks | No |
| Accounts, venues, departments | Yes | No | No | No |

A Department account belongs to one person and one department, so analytics can count both.

**What a department sees on the schedule:** event name, department, venue, date, time and status. It doesn't see remarks, control numbers, tasks, files or readiness. Another department's pencil booking shows only "Pencil booked" and the department's name, not the event.

## The overlap rule

The rule for what counts as an overlap stays the same as today (`VenueClashes`): same venue, same room (an empty room means the whole venue), overlapping days and hours. Rooms are compared by their numbers, however they're typed (since December 23). Back-to-back bookings are fine. No time means all day.

What changes is that an overlap is now **refused**, not only shown as a warning.

- A slot is held by any event that isn't cancelled, and by any pencil booking. Waitlist entries don't hold a slot.
- The rule applies everywhere an event or booking can land: adding an event, changing its date, time, venue or room, restoring a cancelled event, approving a booking, merging two venues, and importing a spreadsheet.
- The check and the save happen together while the venue is locked, so two people saving at the same moment can't both get the slot.
- The office can't add an event over a pencil booking either. It declines the pencil booking first.
- Changing only the name, remarks or tasks of an event doesn't trigger the check, so events that already overlap can still be edited.
- Past overlaps stay as they are. The one upcoming pair (the Band Together rehearsal and jam session on January 29, 2027) must be fixed by the office.
- A typed place ("Other") can't be checked. If the typed text matches a venue on the list, the form asks for the venue to be chosen from the list. Department bookings must always use a venue from the list.

## Booking steps

```
                     slot is free
Department books ───────────────────► PENCIL BOOKED ──approve──► APPROVED (a normal event)
        │                                  ▲   │
        │ slot is taken                    │   ├─decline──► DECLINED (with a reason)
        └──────────► WAITLISTED ───────────┘   ├─cancel───► CANCELLED
                     first in line when        └─date passes► EXPIRED
                     the slot is freed
```

1. The department chooses a venue and date and sees that day's taken hours. It fills in the event name, start and end time, and room or description if needed. Start and end times are required.
2. If the slot is free, the booking becomes **Pencil booked** and holds the slot.
3. If it's taken, the form offers the waitlist with the same details.
4. The office sees "Waiting for approval" on Home and on the Bookings page, oldest first.
5. **Approve** creates the event. **Decline** needs a reason and frees the slot.

**Limits (my calls):** a department can have at most 5 unanswered pencil bookings and 5 waitlist entries. Bookings must be for a future time.

### Backing out

- A department can cancel its pencil booking, its waitlist entry, or an approved booking that hasn't started. Cancelling an approved booking needs a reason.
- The event stays on the schedule as Cancelled, and the office is notified.
- Cancelling frees the slot, and the waitlist moves.
- If the department changes its mind and the slot is taken, it joins the waitlist like anyone else.

### The waitlist

The waitlist is checked whenever a slot is freed: an event is cancelled, deleted or moved, or a pencil booking is declined, cancelled or expires.

- The system goes through the line in the order people joined. Every entry whose slot is now free becomes a pencil booking. Two entries with different hours can both get in.
- This happens in the same step that frees the slot, so nobody can take it in between.
- The office still approves the new pencil booking.
- The office can choose someone else in the line. The department that was first goes back to its place.
- Entries whose date has passed close by themselves.

### Changing an approved booking

A department can ask for a new date, time, venue or room. The old slot stays theirs until the office answers. If approved, the same event moves, so its tasks and files stay with it, and it is marked Rescheduled as it is today. If declined, nothing changes.

## Screens

**Department, Home (My bookings)**

```
My bookings                                   [ + Book a venue ]
----------------------------------------------------------------
CAS Research Forum     Jan 20, 8 AM–5 PM   University Hall   Approved       [Change] [Cancel]
Faculty Meeting        Jan 22, 1–3 PM      PSB MPH           Pencil booked  [Change] [Cancel]
Org Fair               Jan 27, 9 AM–4 PM   University Hall   Waitlist, 2nd in line   [Leave]
Film Showing           Jan 12, 1–4 PM      PSB MPH           Declined: venue under repair
```

**Department, Book a venue**

```
Venue [ University Hall v ]   Date [ Jan 20, 2027 ]
Taken that day:  8 AM–12 PM  CED Seminar
                 1 PM–3 PM   Pencil booked (CON)
Start [ 3:00 PM ]  End [ 5:00 PM ]     Free
Event name [ ................ ]        [ Send booking ]
```

**Office, Bookings**

```
Waiting for approval (3)   Waitlist (2)   Answered
----------------------------------------------------------------
CAS   Faculty Meeting    Jan 22, 1–3 PM   PSB MPH   sent 2 days ago   [Approve] [Decline]
                                                    1 waiting: CON
```

An event with a waitlist shows "2 waiting" in its panel. On the Schedule, pencil bookings appear in their place with a dashed border and a "Pencil booked" label.

## Notifications

| Who | When |
|---|---|
| The department | Approved, declined, moved up from the waitlist, or the office cancelled or moved its event |
| Admins and Officers | A new pencil booking, or a department backed out of an approved event |

The pages always show the true status. Email is an extra: it's sent after the action is saved, and a failed email is logged and never undoes the action.

## Departments list

There are about 130 spellings of department names in 392 events, so departments become a managed list, like Venues: add, rename, merge, hide. Events keep the original text when it doesn't match a department (for example an outside organizer), the same way a typed place works for venues. I'll prepare a spelling-to-department table for the group to check before anything is changed.

**Needed from the group:** the official list of colleges and offices.

## Data

- `departments`: name, short name, active.
- `users.department_id`: required for the Department role only. The role list gains `department`.
- `events.department_id`: optional; the existing `department` text stays.
- `bookings`: who sent it, department, venue, room, event name, description, dates, times, status (pencil, waitlisted, approved, declined, cancelled, expired), reason, who answered and when, when it joined the waitlist, the event it became, and the event it wants to change.

The daily backup already saves every table, so the new ones are included.

## Security changes this needs

Right now, any signed-in account can open any event's tasks, files, PDF report and staff emails. That was fine when only the office had accounts. Before any Department account exists:

- events, tasks, files, reports and My tasks become office-only
- the schedule gives departments the short version above, decided by the server and not only hidden on screen
- a department can open and change only its own department's bookings
- Department accounts can't be given office tasks

## Tests

- Overlaps are refused on each path listed above, and back-to-back bookings are allowed.
- Two bookings for one slot at the same moment: one is saved, one is offered the waitlist.
- The waitlist: order, different hours, declined then next, office picks another, date passed, nobody waiting.
- Backing out of an approved event cancels it, tells the office, and moves the line.
- A requested change keeps the old slot until it's approved.
- A Department account is refused on every office-only address, and never receives remarks, tasks or emails.
- A failed email doesn't undo an approval.

## Depends on

Going online, and the email account used for "forgot password", are separate parts of the revisions. This part works on localhost without them, except that emails aren't sent.

## Left to the builder

Table and route names, button wording, and how the taken hours are drawn.
