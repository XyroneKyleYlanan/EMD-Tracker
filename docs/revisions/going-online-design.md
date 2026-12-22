# Going online and forgot password: design

Date: December 19, 2026. Status: **approved and online** at https://emd-tracker-neu.vercel.app (sample data). The panel asked for a website every department can reach, not for a domain of our own, so this address stays.

## Why

The panel requires the system to be university-wide: online, with a domain, and not on localhost. They also require "Forgot password", because an Admin who is locked out today locks out the whole system. The two go together. A reset link is sent by email, and the link needs a real web address.

## Goals

- Anyone with an account can open EMD Tracker from any device, at a proper web address.
- Anyone who forgot their password can set a new one without asking anybody.
- An Admin can never be locked out for good.
- Everything is free.
- Localhost keeps working, as the backup for presentation day.

## Not included

- Signing up on your own, or signing in with Google. The Admin still creates every account.
- Codes by text message.
- Invitation emails. A new person can use "Forgot password" to choose their own password.

## What would make this a failure

- Someone logs in online with a demo account. Their password is public on GitHub.
- A booking or an approval fails because an email couldn't be sent.
- The site is down on presentation day and there's nothing else to show.

---

## Part 1: going online

### Approaches considered

| Approach | Good | Bad |
|---|---|---|
| **A. Vercel, with a separate database and file storage (chosen)** | Free with no end date. Our Vercel setup already worked for the online test in October and November. | Vercel keeps no files, so files and backups go to a storage service. Files are limited to about 4 MB. |
| B. Microsoft Azure for students | A normal server, so almost nothing changes. $100 credit, no card. | The credit runs out. It depends on Microsoft accepting the school email. More to set up and look after. |
| C. Laravel Cloud | Made for Laravel, the easiest to run. | Free for 30 days only, then $5 a month plus usage. |
| D. NEU's own server | The most official, and best in the long run. | It depends on the IT office, so it can't be promised for January. |

A is for now. D is worth asking for later: Vercel's free plan is meant for personal, non-commercial projects, which fits a capstone but not the university's official system for years. Moving later is only a change of settings.

### The pieces

```
Phone or laptop ──► Vercel (Singapore)      the website and the Laravel server
                      ├──► TiDB Cloud       the database (works like MySQL)
                      ├──► Backblaze B2     uploaded files and daily backups, private
                      └──► Gmail            sends the emails
```

| Piece | Free limit | What we use today |
|---|---|---|
| Database: TiDB Cloud Starter | 5 GB | Less than 1 MB |
| Files: Backblaze B2 | 10 GB, no card needed | No files yet |
| Email: a Gmail account made for the system | 500 emails a day | A few for each booking |

**Why not Aiven again:** its free database turns off when nobody uses it, and someone has to turn it back on by hand.

### The web address

| Option | Cost | Notes |
|---|---|---|
| `something.vercel.app` | Free | Ready on the first day. We use it while building. |
| **A domain from the GitHub Student Pack** | Free for 1 year | Needs proof that you're a student. GitHub doesn't say how long approval takes, so apply early. |
| **`emd.neu.edu.ph`** | Free | The best one, because it belongs to the university. The EMD has to ask NEU's IT office for it. |

We start with the first, and ask for the other two on the same day. Whichever comes first is used, and it can be changed later.

### What changes in the system

1. **Database.** Before making any account, I run our tests on TiDB on this Mac, including the one where many people book the same slot at once. If it doesn't hold, we stop and choose another database.
2. **Files.** Uploads and downloads go to private storage. A download link works for a few minutes only. The size limit goes from 10 MB to 4 MB.
3. **Backups.** Online, Vercel starts one every night. It's the same zip file as today, kept in the private storage, and it can be restored on the Mac.
4. **Emails.** Online, they're sent before the page answers, because Vercel may stop the work after that. It adds about a second. A failed email is still logged and never undoes a booking.
5. **Updates.** One command on the Mac runs the tests, builds the app, backs up the online database, updates it and uploads the new version. It stops at the first problem.

### Safety

On localhost, only people on the same Wi-Fi could reach the system. Online, anyone in the world can try.

- **No demo accounts online.** The update command refuses to continue if any online account still uses `password123`.
- Error pages never show code or settings.
- Other websites can't use our server.
- Login, "Forgot password" and booking have a limit on tries.
- Passwords and keys stay in Vercel's settings and in one file on the Mac that Git ignores. They never go to GitHub.
- Search engines are told not to list the site.
- The online copy holds real names and email addresses, so the EMD has to agree first.

### Which copy is the real one

The online version starts as a copy of the Mac's data, with the demo accounts replaced. From then on, **online is the real one**. The Mac is for building and testing, and for presenting if the internet fails.

---

## Part 2: forgot password

### Steps

```
Login ──► "Forgot password?" ──► type your email ──► "If it has an account, we sent a link."
                                                              │
              Login ◄── "Password changed" ◄── new password ◄─┘ link in the email
```

1. The message is the same whether or not the email has an account, so nobody can use it to find out who does.
2. The link works once, for 60 minutes. Asking again cancels the old link.
3. After the change, every device signed in to that account is signed out.
4. The person gets an email saying the password was changed, in case it wasn't them.
5. A deactivated account gets no link.

### Screens

Same card, colors and password box (with the eye) as the login page.

```
        Forgot password                         New password
  Enter your email and we'll send         New password      [ ........ 👁 ]
  a link to set a new password.           Type it again     [ ........ 👁 ]
  Email  [ ...................... ]       [ Save password ]
  [ Send link ]       Back to login
```

### So an Admin is never locked out

1. **The email link.** It works for Admins like everyone else.
2. **A second Admin account.** The Accounts page shows a small note while there's only one.
3. **The last resort.** A command on the Mac makes a reset link for any account, in case the email account itself is lost.

### Real email addresses

Addresses like `admin@emd.test` can't receive email, so every online account needs a real one. For the demo, one Gmail inbox can serve all of them: emails to `name+admin@gmail.com` and `name+officer@gmail.com` both arrive at `name@gmail.com`.

---

## What only the group can do

I can't create accounts or type passwords for you. I'll give the exact clicks for each one when we get there.

| # | What | When |
|---|---|---|
| 1 | Make one Gmail account for the system, with 2-Step Verification on. The group owns it, and it can be handed to the EMD. | First |
| 2 | Apply for the GitHub Student Pack (school ID or class schedule) | First, because the wait is unknown |
| 3 | Ask the EMD to agree to the data being online, and to request `emd.neu.edu.ph` | First |
| 4 | Make the TiDB Cloud and Backblaze accounts, using that Gmail | After the database test passes |
| 5 | Ask the adviser to confirm in writing that the panel's list replaces the old rules: no outside services, local network only | Before the paper is updated |

## Tests

- A reset link works once, stops after 60 minutes, and fails if it's changed or belongs to another account.
- An unknown email, a deactivated account and a real account all get the same answer.
- Old devices are signed out after a reset, and the old password stops working.
- Too many tries are refused.
- All current tests and the many-people booking test pass on TiDB.
- Online, for all four roles on desktop and phone: log in, book, approve, upload, download, export, report, reset a password.
- A nightly backup can be restored on the Mac.

## Order of work

1. Forgot password, on localhost. (done)
2. The database test on TiDB. (done, see below)
3. Files, backups, emails and the safety list. (done)
4. The update command, then the first online version on `vercel.app`. (done, December 21)
5. ~~The real domain.~~ Not needed (December 21): the panel asked for a website, not a domain.

## What the database test showed

Run on December 19, 2026 on a Mac, with TiDB 8.5.3 (what new TiDB Cloud databases get) and two database servers, like online.

- **All 174 tests pass on TiDB**, and the pages work in the browser.
- **Our data moves there and back unchanged**, with our own backup: 392 events and all 15 links between tables, in 9 seconds.
- **Two bookings still can't share a slot**, even through two different database servers: 10 people saving the same slot at once, 10 times, always one winner.
- **One problem found and fixed.** Each TiDB server hands out its own numbers, so a later booking can get a smaller number. The waitlist used those numbers to know who was first. It now uses the time they joined.
- **Another one found and fixed:** a backup couldn't be restored into an empty database, which is what a new computer or a new online database is.
- **The free plan is enough.** Opening a page uses about 10 of the 50 million free units a month.
- TiDB is slow at creating tables, so an update that changes the database takes longer. Normal use isn't affected: pages answered in under 0.1 seconds.

**Rule for new code:** never use an id to tell what came first. Use the time.

## What was built for step 3

| Part | How it works |
|---|---|
| Files | `FILESYSTEM_DISK=s3` keeps them in the private storage. A download is a signed link that stops working after five minutes. |
| Upload limit | One setting, `MAX_UPLOAD_KB`. The pages show whatever the server says. |
| Backups | Vercel opens `/api/nightly` at 2 AM Manila time with a secret. The newest 14 are kept. `backup:download` brings one to a computer, where `backup:restore` works as usual. |
| Emails | Sent before the page answers when running on Vercel. One bad address doesn't stop the others. |
| Safety check | `php artisan app:check-online --env=online` goes through the safety list and refuses if anything is wrong: a demo password, a fake email, files anyone can open, a wrong Gmail password. |
| Other websites | Can't use the server, show our pages inside theirs, or run their code in them. |

The settings are listed in `backend/.env.online.example`. The real ones go in `.env.online`, which Git ignores.

**Backblaze:** set the bucket's lifecycle to "Keep only the last version". Otherwise deleted files and old backups keep using space.

**Not tried yet:** the real Backblaze, Gmail and Vercel, because they need the accounts. The storage was tested with a small stand-in that checks every signature. `app:check-online` tests the real ones first.

## The first online version (December 21, 2026)

- Address: **https://emd-tracker-neu.vercel.app** (`emd-tracker.vercel.app` belongs to someone else).
- All accounts are owned by the project's own Gmail, so they can be handed to the EMD in one go: Gmail, TiDB Cloud (Starter, Singapore), Backblaze (private bucket) and Vercel (Hobby).
- Sample data only. Every sample account has an address in the project's inbox, like `emdtracker+admin@gmail.com`, and a password typed when the data was loaded.
- Tested live: every role and page, uploads and downloads through Backblaze, the PDF report, the Excel export, a booking and its emails, and the nightly backup. Pages answer in about 1 to 1.5 seconds.
- Found while going online: Vercel doesn't make Laravel's list of add-ons, so the list from a computer (which includes tools only used while developing) broke every page. That list isn't uploaded anymore, and Laravel makes its own on Vercel.

**To update it:** double-click `deploy.command`. It tests, checks, builds, sends the settings, backs up and updates the database, uploads, and stops at the first problem.

**PHP on Vercel (December 22, 2026):** Vercel has no PHP of its own, so a free add-on (`vercel-php`) brings it. It moved from PHP 8.3.8 to 8.4.27 (`vercel-php@0.8.0`). Its owner closed that project on October 29, 2026, so it won't get new versions. That's fine for the capstone. Before the university depends on the website for years, move it to a normal PHP host or the university's own server: it's a standard Laravel app, so only the settings change.

**If the nightly backup stops** for two days, the Admin's Home says so. Check Cron Jobs in the project's settings on Vercel.

## Left to the builder

Names of commands and settings, the wording of the emails, and how many nightly backups to keep.
