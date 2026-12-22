# Evaluation Checklist: Usability Test, SUS and ISO/IEC 25010

**Status (December 1, 2026): the evaluation is done.** The EMO answered all three forms on **November 20, 2026**: three users, one per role. The Administrator and Officer used the MacBook (localhost, demo data), and the Staff member used a phone with the online version and a practice account. Afterwards (November 24), the online practice data was removed and the MacBook was switched back to the EMO's real data. `evaluation-scoring.xlsx` has all three respondents' answers (typed in by the group, checked December 1), and `tcer.html` shows the usability results. **Next:** write Objective 4's results from them.

These files are the latest versions. If anyone changes a form's wording, change both the HTML file and the `_FINAL` PDF, and make the same change in `evaluation-scoring.xlsx` (task names, ISO statements, and the SUS formula if the SUS changes).

Files, all in this folder:

| File | What it is |
|---|---|
| `EMO Tracker Usability Test_FINAL.pdf` | Page 1: guide for the observers. Then, for each role, its task sheet and its closing questions page (7 pages) |
| `EMO Tracker System Usability Scale (SUS)_FINAL.pdf` | 10 positive statements (all-positive SUS), 1 page |
| `EMO Tracker ISO 25010 Questionnaire_FINAL.pdf` | 22 statements and 3 remarks questions, 3 pages |
| `evaluation-scoring.xlsx` | Type the answers here; it computes everything |
| `Program flow.pdf` | Sample file for usability task 9 (copied to the MacBook's Desktop on November 19) |

---

## 1. Before the visit (done)

- [x] The adviser (and the prof) approve the three forms. Make any wording change in both the form and `evaluation-scoring.xlsx`.
- [x] Ask the adviser whether the evaluation date leaves enough time to write the results before the defense.
- [x] Put the November 14 update (the Schedule filters) on the online version, emo-tracker-one.vercel.app, so the EMO can try it before answering the questionnaires. Done November 14.
- [x] Prepare the online version for the Staff session: the practice account `anna.staff@emo.test` / `password123` is active again, and the practice event "Freshmen Orientation 2026" (December 3, typed location "Practice event (usability test)") has her 5 tasks, including "Print ID lanyards". Done November 19.
- [x] The morning of the visit, open emo-tracker-one.vercel.app on the Staff phone. If every page says "Server Error", the database is off: power it on in Aiven, then log in as Anna to check her Home shows 2 open tasks. Log out again.
- [x] Set a time with the EMO: 3 users (one Administrator, one Officer, one Staff), about 40 minutes each.
- [x] Print for each user: their role's task sheet and closing questions page, the SUS and the ISO questionnaire, plus 2 spares of each. Print the observers' guide (page 1 of the usability test).
- [x] Bring the MacBook and its charger, a phone with mobile data or Wi-Fi for the Staff user (online version), a stopwatch (any phone) and pens.

## 2. On the day: set up the MacBook (done November 20; kept for a re-run)

The Administrator and Officer sessions use the **demo data**, never the EMO's real schedule. The empty demo database (`emo_tracker_demo`) already exists. (The Staff session is on the phone with the online version; nothing to set up on the MacBook for it.)

1. Open `backend/.env` and change `DB_DATABASE=emo_tracker` to `DB_DATABASE=emo_tracker_demo`. Save.
2. In Terminal:
   ```
   cd ~/Projects/EMDTracker/backend
   php artisan config:show database.connections.mysql.database
   ```
   It must end with **emo_tracker_demo**. If it says `emo_tracker`, **stop**: step 1 didn't save.
3. Load the demo data (type `yes` if asked):
   ```
   php artisan migrate:fresh --seed
   ```
4. Double-click `start.command`. Log in as `admin@emo.test` / `password123` to check.
5. **Before the Administrator and before the Officer:** run step 3 again, so each starts with the same data.
6. **After the last user:** close the Terminal windows, change `.env` back to `DB_DATABASE=emo_tracker`, and run the step 2 command again. It must say `emo_tracker`. (Done November 24: 391 events and 10 accounts, checked.)

## 3. Each session, in this order

1. Explain the consent note, and write the same Respondent No. and the date on all three forms.
2. **Usability test:** one proponent reads each task and keeps time; another writes. Don't help unless the user is stuck for 3 minutes (check "With help"). After each task, ask how easy it was, from 5 (very easy) to 1 (very difficult), and circle the number.
3. **SUS:** the user answers alone.
4. **ISO/IEC 25010 questionnaire:** the user answers alone.
5. Collect all three forms.

## 4. After the visit

- [x] **Online cleanup:** the practice event "Freshmen Orientation 2026" was deleted from the online version and `anna.staff@emo.test` deactivated again. Done November 24.
- [x] Type the answers into `evaluation-scoring.xlsx`: the Usability test, SUS, ISO ratings, Respondents and Comments tabs. It has exactly three respondents (1 = Administrator, 2 = Officer, 3 = Staff); if the forms are numbered differently, change the numbers to match. Check every number against the paper forms.
- [ ] **Chapter 3:** write the evaluation method section (the notes on pp. 67 to 70). Every fact and date is in guide Section 6; the notes in the paper have three wrong facts, so don't write from them.
- [ ] **Chapter 4, Objective 4:** Table 4.6 (usability test, from `tcer.html`; the professor approved the group's own TCER on December 2), Table 4.7 and Figure 4.27 (ISO/IEC 25010), Table 4.8 (SUS), the comments, the improvements after the evaluation, the limits, and "Overall, Objective 4 was met" only if the results support it. Order and layouts: guide Section 5.4.
- [x] **Figures 3.1 and G.2 and p. 41:** redrawn with the pilot, the evaluation (November 20) and the defense (the week of December 7), and replaced in the paper. Done December 1.
- [ ] **Appendix B:** add the three blank forms (each HTML file has a Copy button). Add their names under Appendix B in the table of contents.
- [ ] **Appendix C:** the answered forms or their summary, with no names, and the full TCER (`tcer.html`, Copy full TCER, or the pages of `TCER_EMO_Tracker.pdf`).
- [ ] **Chapter 5:** summary, conclusions and recommendations (guide Section 7).
- [ ] **Last:** table of contents, List of Figures, List of Tables, and the title page date.

## 5. Still waiting for the EMO's answer (not the forms)

- ~~The number of members and their positions~~ Confirmed December 1: seven people (Director, Ministrong Tagasubaybay, two Staff, three Sound Operators), four of whom use the system. Fixes: guide Section 8; Figure G.1 redrawn.
- Where the backups go: pp. 21, 55.
