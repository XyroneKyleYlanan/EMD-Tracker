# The assistant (chatbot): design

Date: December 22, 2026. Status: **approved and built**.

## Why

The panel requires a chatbot that uses RAG and really helps with the system. Not one that only answers FAQs: a person should be able to ask if an event exists or which days are free this month, or tell it to book an event.

**RAG** (retrieval-augmented generation) means that before the AI answers, the system looks up the facts and gives them to it. The AI writes the sentence; the facts come from our database.

## Goals

- Answers questions about the schedule, free days and times, and bookings, from what's in the database at that moment.
- Prepares a booking from one sentence. The person checks it and sends it.
- Explains how to use the system, for the role of the person asking.
- Understands English, Filipino and a mix of both.

## Not included

- Approving, declining or cancelling by chat. It says where to click.
- Voice, files, and chats saved on the server.
- Questions that have nothing to do with the system.

## What would make this a failure

- It shows someone what their own pages don't.
- It books something nobody confirmed, or gets around the overlap rule.
- It makes up an event or a free time.
- The rest of the system stops working when the AI service is down.

## Approaches considered

| Approach | Good | Bad |
|---|---|---|
| **A. Look up live data for each question (chosen)** | Always up to date. The lookups follow the same rules as the pages. | Needs an AI service. |
| B. Train our own model on the schedule | No outside service while answering | Out of date after the next booking. Can't check permissions. Needs data and hardware we don't have. |
| C. Fixed questions and answers | Simple and free | What the panel said they don't want. |

**On "training" the chatbot:** we don't retrain a model. We teach it with a written guide of the system and give it lookups. A new event is known the moment it's saved.

## How it works

1. The person asks. The server adds today's date, the person's role, the names of the venues and departments, and the parts of the guide for that role.
2. The AI chooses which lookups it needs. The server runs them **as that person** and returns only what they may see.
3. The AI answers from those results.

| Lookup | What it gives | Who has it |
|---|---|---|
| Schedule | Events and pencil bookings by name, venue, department or date. "How many" and "which has the most" get totals by venue, department, year and month, counted by our code: all years, like the Analytics page, unless a year is named. For the EMD, also why an event is At Risk or Critical | Everyone |
| Free times | Free days and hours of one venue, or of all venues | Everyone |
| Bookings | A department's own bookings; everyone's open bookings for the EMD | Everyone |
| My tasks | The person's own tasks: name, event, due date, priority and status. Nobody else's | Admin, Officer, Staff |
| Prepare a booking | Checks the slot and shows a card. **Saves nothing.** | Department, Admin |

The free hours are worked out by our code, not by the AI, using the same overlap rule as booking.

An event's name on the card must be one the person typed. If the AI makes one up, the server refuses the card and the AI asks for the name.

**The card.** A department presses **Send booking**, or **Join the waitlist** when the slot is taken. That uses the same address as the Book a venue page, so every rule is checked again when it's pressed. For the Admin the card opens the New event form, already filled in.

## Privacy

What is sent to the AI service: the question and the chat so far, the person's role and department, names of venues and departments, and the name, department, venue, date, time and status of events and bookings. When someone in the EMD asks about their tasks: the name, event, due date, priority and status of their own tasks.

What is never sent: the names of the people who use the system, emails, passwords, remarks, control numbers, descriptions, reasons, other people's tasks, and files.

- Another department's pencil booking shows only who booked, never what for. The same as on the Schedule.
- Chats aren't saved by the system. They're gone when the page is reloaded or the person logs out.
- Google's free plan may use what it receives to improve its products, and people may review it. That's acceptable for sample data. **Before the real schedule is used, the EMD has to agree, or the university moves to a paid plan**, where Google doesn't do that.

## The AI service

Google Gemini's free plan, through Laravel's official AI package. `gemini-3.1-flash-lite` answers. When it's busy or its free questions for the day are used up, `gemini-3.5-flash-lite` answers. The older model goes first because it was faster when we asked both the same 12 questions on December 22, 2026: 1.9 seconds on average against 6.8. Google ends it on May 7, 2027, and from that day the system asks only the newer one.

The service is one setting (`AI_PROVIDER`). Moving to a paid plan or to another company needs a new key, not new code.

## Limits

- 30 questions per person per day, and 10 per minute, so one person can't use up everyone's share.
- When the AI service doesn't answer, the chat says it's busy. Nothing else is affected.
- A model that was stuck or used up is asked last for the next five minutes, so people don't wait 12 seconds for it again and again. When both have failed, the one that failed longest ago goes first.
- After 8 seconds without an answer, the chat says that it's still looking.

## Look

A round button at the bottom right of every page after login. It opens a panel in the style of the system, full screen on a phone. The first time, it shows a few example questions to tap.

## Checks before it's done

- Tests: each role's lookups, private names, nothing saved without the button, each limit, and the AI service being down.
- About 20 usual questions asked with the real service, compared with the database.
- Every role, on desktop and phone.
