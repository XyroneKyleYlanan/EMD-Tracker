# Analytics: design

Date: December 22, 2026. Status: **approved and built**.

## Why

The panel requires analytics that are useful: how many bookings each venue gets per year, which departments book, and more ideas of our own. Today's page counts events and tasks, but it can't answer "which venues should the university take care of first?" or "when should the EMD expect the most work?"

## Goals

- Bookings per venue, year by year.
- Bookings per department, year by year.
- The busiest months and days of the week.
- How online booking is going: requests, approvals, waitlists, and how fast the EMD answers.
- The answers first, the details below.

## Not included

- Guesses about the future. The schedule covers too few months for that.
- A PDF or Excel report of this page. It can come later if the EMD asks for it.
- Sending anything to another service. Everything is counted by our own code.

## What would make this a failure

- A number on this page that the Schedule doesn't agree with.
- A chart that says a department books little, only because its name was typed in different ways.
- An almost empty page in the first weeks of a new year.

## Approaches

| Approach | Good | Bad |
|---|---|---|
| **A. Grow the Analytics page (chosen)** | One place, same design, always up to date, free | The page gets longer |
| B. A separate Reports page | Analytics stays short | Two pages with numbers, and people won't know which one to open |
| C. An outside tool, such as Looker Studio | Many kinds of charts | The schedule leaves the system, and it looks like another product |

## The page

From top to bottom:

| Part | What it shows |
|---|---|
| Year | A dropdown like the one on the Schedule: "All years" or one year. It replaces This week, This month, This year and All time. It opens on "All years", so January isn't empty |
| Three answers | The most used venue, the department that books the most, and the busiest month |
| Bookings per venue | The top 8 with a column for each year, up to the last 3, and "Show all". Clicking a venue shows which departments booked it, with the same columns. "Others" is for offices that aren't on the department list and events without a department |
| Bookings per department | The same, for departments |
| Busiest times | Events by month and by day of the week |
| Online bookings | Requests, approved, on a waitlist, and the average time to answer |
| Events | Upcoming, ongoing, completed, cancelled, rescheduled, and now external as a sixth card instead of its own box |
| EMD preparation | No changes |

Admin and Officers see it, as today. Cancelled events don't count for venues, departments and busiest times.

## Which department is it?

Departments used to be typed by hand, so the same one is written in several ways ("Medtech", "College of Medical Technology", "CMT"), and none of the older events are linked to the department list.

- An event counts for a department when the typed text is its name or its short name. "College of Nursing" and "Nursing" are the same. "CBA/COA" counts for both.
- A short name inside a longer text counts too, such as "CBA - HRDM". It has to be a whole word with the same capitals.
- **Manage departments** gets one new box, "Also written as", where the Admin can add other spellings, such as "Medtech".
- Offices that aren't on the list yet, such as Guidance or ROTC, can be added there as departments.
- Manage departments counts events the same way, so the two pages agree.
- What's still unmatched is never hidden. The page says how many events that is, and lists the names.

The events themselves are never changed by this.

## The live website

It has only a few sample events, too few for these charts. The sample data gets about a year and a half of made-up events, so the page can be shown there. No real data is used.

`HistorySeeder` makes them. No two share a venue on the same day, so nothing overlaps. It refuses to run on anything but the sample data, and it only runs once.

## Checking it

- Tests compare every number with a small schedule counted by hand, including cancelled events, events over several days, two departments on one event, and a year with nothing in it.
- On the EMD's own schedule, the totals are compared with separate counts made directly in the database.
- Looked at on a computer and on a phone, as the Admin and as an Officer.
