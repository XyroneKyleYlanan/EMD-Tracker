# EMD Tracker

A web application for event planning and task management with rule-based event readiness classification, built for the Events Management Department of New Era University.

**Capstone · BSIT · NEU**

---

## Tech Stack

- **Frontend:** React + Vite + Tailwind CSS v4
- **Backend:** Laravel 13 + Sanctum (PHP 8.3 or newer)
- **Database:** MySQL 8.4
- **Online:** Vercel, TiDB Cloud, Backblaze B2 and Gmail (free plans)
- **On one computer:** Laragon on Windows, Homebrew on Mac
- **Charts:** Recharts
- **Calendar:** FullCalendar
- **PDF generation:** barryvdh/laravel-dompdf

---

## Features

1. **Event Planning & Scheduling** — Calendar and list views, plus a Schedule page laid out like the office's sheet (one year at a time, colored by building), where every column header opens its own filter. Every event is Internal or External, shows its status (Upcoming, Ongoing, Completed, Cancelled), and notes when it was rescheduled
2. **Task Assignment & Tracking** — Tasks per event, each with an owner, due date, priority and status; everyone has a My tasks page
3. **Rule-Based Event Readiness Classification** — Hardcoded On Track / At Risk / Critical rules that also say why, plus an Analytics page with bookings per venue and department for each year, the busiest months and days, and how fast bookings are answered
4. **Reports & Document Management** — PDF event reports, Excel or CSV export of the Schedule, and file upload and download (PDF, Word, Excel, JPG, PNG, up to 10 MB)
5. **No Double Bookings** — Two events or bookings can never hold the same venue and time, even when two people save at the same moment
6. **Add to Google Calendar** — One click opens Google Calendar with the event filled in. An event over several days repeats its hours each day
7. **Online Booking** — Other departments see a venue's free hours and book it themselves. A booking is penciled in until the EMD approves it, and a waitlist takes over when a slot is freed
8. **Assistant** — A chat on every page that answers from the live schedule: events, free days and times, bookings, your own tasks, and how to use the system. Tell it to book, and it prepares the booking for you to check and send. It sees only what your own account can see

**Safe to use:** "Forgot password" by email, a question before anything important (adding, changing or deleting an event, sending a booking, logging out), and a warning before a half-filled form is closed.

Also included: automatic daily backups (database and documents), and a one-time import of the EMD's schedule spreadsheet.

## User Roles

- **Administrator** — Full access: manages the schedule (adds, edits, cancels and deletes events), answers bookings, and manages venues, departments and user accounts; the only role that can delete documents
- **Officer** — Answers bookings and prepares events: adds and edits tasks, uploads documents, makes reports, views Analytics, exports the Schedule
- **Staff** — Sees every event and the Schedule, and updates the status of their own tasks
- **Department** — Another college or office: books venues, changes or cancels its own bookings, and sees a short version of the Schedule. It can't open the EMD's tasks, files or reports

---

## First-time Setup

### Prerequisites
- [Laragon](https://laragon.org) (includes PHP 8.3 and MySQL 8.4)
- [Node.js 20+](https://nodejs.org) and npm
- Composer (bundled with Laragon)

### 1. Clone the project

```bash
cd C:\laragon\www
git clone https://github.com/XyroneKyleYlanan/EMO-Tracker.git EMDTracker
```

The project must live inside Laragon's `www` folder — i.e., `C:\laragon\www\EMDTracker\`.

### 2. Start Laragon
Open Laragon → click **"Start All"**. This starts MySQL (the app doesn't use Laragon's Apache).

### 3. Backend setup
Open **Terminal → Laragon Terminal** (this gives you the correct PHP path automatically).

```bash
cd C:\laragon\www\EMDTracker\backend

composer install
cp .env.example .env  # if .env doesn't exist
php artisan key:generate
```

### 4. Create the database
In Laragon, click **Database** → create database `emd_tracker`.

Or via terminal:
```bash
mysql -u root -e "CREATE DATABASE emd_tracker CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

### 5. Run migrations + seed demo data
```bash
php artisan migrate:fresh --seed
php artisan storage:link
```

Only run `migrate:fresh` on a new, empty database: it deletes everything first.

### 6. Frontend setup
Open a second terminal:

```bash
cd C:\laragon\www\EMDTracker\frontend
npm install
```

---

## Running the App

> **At the EMD office, use office mode instead:** EMD Tracker starts with Windows and opens from a desktop icon, with no terminal windows and no Node.js on the laptop. See **[office/INSTALL.md](office/INSTALL.md)**. The launchers below are for development.

First make sure **Laragon is running** (open Laragon → "Start All").

### Easy way — one-click launcher (recommended)

Double-click **`start.bat`** in the project root (`C:\laragon\www\EMDTracker\start.bat`).

It automatically:
1. Finds Laragon's PHP and applies any database changes that came with a new version (saving a backup first)
2. Starts the Laravel backend in its own window
3. Starts the React frontend in its own window
4. Opens `http://localhost:5173` in your browser after 5 seconds

To stop the app, close the two CMD windows that opened.

### Manual way — two terminals

If you prefer to run the servers yourself:

**Terminal 1 — Backend**
```bash
cd C:\laragon\www\EMDTracker\backend
php artisan serve
```
Runs Laravel on `http://127.0.0.1:8000`.

**Terminal 2 — Frontend**
```bash
cd C:\laragon\www\EMDTracker\frontend
npm run dev
```
Runs Vite on `http://localhost:5173`.

### Open the app
- Local: **http://localhost:5173**
- LAN (from any device on the same WiFi): **http://YOUR-LAPTOP-IP:5173** (e.g., `http://192.168.1.5:5173`)

Find your laptop's IP with `ipconfig` (look for IPv4 Address under your WiFi adapter).

---

## Running on Mac

The steps above are for Windows with Laragon. On a Mac, use [Homebrew](https://brew.sh) instead.

### First-time setup (Mac)

**1. Install the tools** (one time):

```bash
brew install php@8.3 composer mysql@8.4 node
brew services start mysql@8.4
echo 'export PATH="/opt/homebrew/opt/php@8.3/bin:/opt/homebrew/opt/mysql@8.4/bin:$PATH"' >> ~/.zshrc
source ~/.zshrc
```

The `export PATH` line is needed because Homebrew doesn't link versioned PHP and MySQL automatically.

**2. Clone the project** (any folder works on Mac, e.g. `~/Projects`):

```bash
cd ~/Projects
git clone https://github.com/XyroneKyleYlanan/EMO-Tracker.git EMDTracker
```

**3. Backend setup:**

```bash
cd ~/Projects/EMDTracker/backend
composer install
cp .env.example .env
php artisan key:generate
mysql -u root -e "CREATE DATABASE emd_tracker CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
php artisan migrate:fresh --seed
```

Only run `migrate:fresh` on a new, empty database: it deletes everything first.

**4. Frontend setup:**

```bash
cd ~/Projects/EMDTracker/frontend
npm install
```

### Running the app (Mac)

In Finder, open the `EMDTracker` folder and double-click **`start.command`**. A Terminal window opens, checks that MySQL is running, applies any database changes (saving a backup first), starts both servers, opens `http://localhost:5173`, and prints the address other devices on the same WiFi can use. To stop the app, press **Control + C** in that window, or just close it.

If macOS says the file can't be opened, right-click it, choose **Open**, then click **Open** again. You only need to do this once.

You can also start it from Terminal:

```bash
cd ~/Projects/EMDTracker
bash start.command
```

The first time, macOS may ask whether to allow incoming connections for `node`. Click **Allow**, or phones on the WiFi won't be able to connect.

If MySQL isn't running (for example after a restart), start it with `brew services start mysql@8.4`.

The other commands in this README (resetting demo data, running tests) are the same on Mac. Just use your Mac path, e.g. `cd ~/Projects/EMDTracker/backend`.

---

## Updating to a New Version

1. In the project folder, run `git pull`.
2. In `backend`, run `composer install`. In `frontend`, run `npm install`.
3. Start the app with `start.bat` (or `start.command` on Mac). It applies any database changes itself, after saving a backup. If you start the servers by hand instead, first run `php artisan app:update-database` in `backend`.

Never use `php artisan migrate:fresh` to update: it deletes all the data.

---

## Demo Login Credentials

All demo accounts use password: **`password123`**

| Email | Role |
|---|---|
| `admin@emd.test` | Administrator |
| `maria.officer@emd.test` | Officer |
| `juan.officer@emd.test` | Officer |
| `anna.staff@emd.test` | Staff |
| `mark.staff@emd.test` | Staff |
| `joy.staff@emd.test` | Staff |
| `paolo.staff@emd.test` | Staff |
| `liza.staff@emd.test` | Staff |
| `ben.staff@emd.test` | Staff |
| `carla.staff@emd.test` | Staff |
| `cas@emd.test` | Department (College of Arts and Sciences) |
| `ced@emd.test` | Department (College of Education) |

---

## Resetting Demo Data

**Careful:** `php artisan migrate:fresh --seed` deletes everything in the database it runs on, including the EMD's real schedule. Only run it on a separate demo database:

1. Create a database named `emd_tracker_demo` (same as step 4 above, with that name).
2. In `backend/.env`, change `DB_DATABASE=emd_tracker` to `DB_DATABASE=emd_tracker_demo`.
3. In `backend`, run `php artisan migrate:fresh --seed`. This loads about 330 made-up events from the last year and a half, 18 tasks, the 10 demo accounts and a sample document.
4. To switch back to the real data, change `DB_DATABASE` back to `emd_tracker` and restart the app.

Deleted something by mistake? The app backs up each database once a day. `php artisan backup:list` shows the backups, and `php artisan backup:restore` brings back the newest one. It saves the current data first as a `before-restore-...` snapshot, so a wrong restore can be undone with `php artisan backup:restore before-restore-...` (the name `backup:list` shows).

---

## Forgotten Passwords

"Forgot password?" on the login page sends a link by email, once an email account is set in `backend/.env` (see the `MAIL_` lines in `.env.example`). Without one, an Administrator can set a new password on the Accounts page. If no Administrator can log in, make a link on the computer that runs the app:

```bash
cd C:\laragon\www\EMDTracker\backend
php artisan app:reset-password someone@neu.edu.ph
```

## Online Version

Online at **https://emd-tracker-neu.vercel.app** (sample data). To put a new version online, double-click **`deploy.command`** in the main folder. It stops at the first problem, before anything online changes.

The design is in [`docs/revisions/going-online-design.md`](docs/revisions/going-online-design.md), and the settings are explained in `backend/.env.online.example`. Before every online update, this says if it's safe to go:

```bash
php artisan app:check-online --env=online
```

## The Assistant

The chat uses retrieval-augmented generation (RAG): for every question the server looks up the facts in the database, as the person who asked, and an AI service writes the answer from them. How it works and what is sent is in [`docs/revisions/chatbot-design.md`](docs/revisions/chatbot-design.md).

It needs a free Google Gemini key: make one at [Google AI Studio](https://aistudio.google.com/apikey) and set `GEMINI_API_KEY` in `backend/.env`. Without a key everything else still works.

- **What it knows:** the lookups are in `backend/app/Ai/Tools`, and the guide it reads is in `backend/resources/assistant`. When a page changes, change the guide too.
- **Free plan:** Google may read what it's sent. Use it with sample data, and move to a paid plan (same setting, no new code) before the real schedule goes online.
- **Other settings:** `AI_DAILY_QUESTIONS` (30 per person), `AI_MODEL`, and `AI_PROVIDER` for another AI service.

## Running the Tests

```bash
cd C:\laragon\www\EMDTracker\backend
php artisan test
```

The tests use a temporary in-memory database, so they never touch your demo data. The 251 tests cover the readiness rules, event statuses, double bookings, online booking and its waitlist and emails, the assistant, forgotten passwords, roles and access, the completed-event lock, backups, the schedule import and export, documents and PDF reports.

---

## Project Structure

```
C:\laragon\www\EMDTracker\
├── README.md                 This file
├── ROADMAP.md                Phased build log
├── docs/                     Architectural overview (OVERVIEW.md), demo accounts
│   └── paper/                Capstone paper reference, copy-ready tables, screenshots, diagrams
├── start.bat                 One-click launcher (Windows, development)
├── start.command             Double-click launcher (Mac, development)
├── office/                   Office mode for the EMD's laptop: setup, launcher, install guide (INSTALL.md)
├── backend/                  Laravel app
│   ├── app/
│   │   ├── Ai/                      The assistant and its lookups
│   │   ├── Http/Controllers/Api/   API endpoints
│   │   ├── Http/Middleware/         Roles, JSON, finished events, daily backup
│   │   ├── Models/                  Eloquent models
│   │   └── Services/                Readiness, bookings, overlaps, import/export, backups
│   ├── database/
│   │   ├── migrations/              Schema definitions
│   │   └── seeders/                 Demo data
│   ├── resources/views/pdf/         PDF Blade templates
│   └── routes/api.php               API routes
└── frontend/                 React + Vite app
    └── src/
        ├── components/              Reusable UI
        ├── contexts/                Auth + Toast providers
        ├── lib/                     api.js, download.js, format.js
        └── pages/                   Page-level components
```

---

## Roadmap & Progress

See `ROADMAP.md` for the phased build log and what's next. Materials for the Capstone 2 paper are in [`docs/paper`](docs/paper/).

---

## Important Notes

- **The rules changed after the Capstone 2 defense.** Capstone 1 and 2 were built with no external services, no AI and only the office's network. The panel at the Capstone 2 defense required a website every department can reach, and a chatbot that answers from the live data, and the professor told the group to follow the panel. So EMD Tracker now runs online on free plans: Vercel (website), TiDB Cloud (database), Backblaze B2 (files and backups) and Gmail (emails).
- **The readiness classification is still rule-based**, with no AI: hardcoded rules in `App\Services\EventClassifier`.
- **It still runs on a laptop too** (Laragon on Windows, Homebrew on Mac), for development and as a backup.
- **UI component libraries are allowed** (FullCalendar, Recharts, Tailwind, axios). These are visual tools, not feature APIs.

---

## Team

- Ylanan, Xyrone Kyle E.
- Bacena, Phil Jade P.
- Sy, Joana Daphne T.
- Zabala, Jean Simone L.

**Adviser:** Prof. Teresita C. Alcantara

---

*For internal use by the Events Management Department, New Era University.*
