# Onboarding POC and Next Steps Brainstorm

**Status:** Brainstorm, started 2026-12-27 (James, after the NewGuy walkthrough). Nothing below is decided unless it's under Decisions.
**Related:** claude/Profile-Page-Brainstorm.md, claude/Member-Dashboard-Brainstorm.md, claude/Find-a-Team-Brainstorm.md, claude/Help-Video-How-To-Join-Script-Draft-1.md, claude/County-Property-Tax-Mapping-To-Do.md, claude/Automation-Ideas.md.

## James's asks (2026-12-27)
1. Where are we on onboarding?
2. Once onboarding works end to end (proof of concept), make **a help video for each step**. (James: "I should have recorded signing up for GitHub today.")
3. A system where **members research with their own AI and build their own county maps**, so James only **verifies**.
4. Can James use his **OpenAI account in a limited way to monitor the website**?

## 1. Onboarding status (as of Team Sync 0.30.2)
**Built and tested with NewGuy:**
1. Sign up with call sign and ZIP; County, State box (0.24–0.25).
2. Sign-in lands on the profile; members kept out of wp-admin; no black toolbar (0.28.0).
3. Profile: debt clock, icon bar, finish line with drawn marks (0.26–0.28).
4. Alerts (BuddyPress Notifications on).
5. My Map: find home, who taxes your lot, Compare lots (0.28.1 fix).
6. GitHub step: box in Base under ZIP, gold banner until filled, checked against GitHub (0.28.2).
7. How to join a team guide; Find a team tab with Runtime bars and team cards (0.29–0.30.2).

**Built, not yet tested:** Ask to join → admin Approve → GitHub links for the admin → roster sync → finish line 5 of 5 (0.29.0).

**To finish the proof of concept (one sitting):** NewGuy asks to join Team Sedgwick County; Longbow approves; Longbow uses the three GitHub links (call sign file, org invitation to NewGuy-RR, roster file); NewGuy accepts GitHub's email; next sync puts NewGuy on the team; finish line reads 5 of 5.

**Not built yet (decided, in the build queue):** 14-day clock, Lapsed, reminder emails, 90-day delete; automatic GitHub invitation (needs a GitHub token on the server); RESTART issue; invite codes and preloaded teams for recruits; Needs-you card and Next-group bar; help center (help/ folder) and state-aware Help; Train guided lessons; comment-qualifying video page; My Officials and the Write page; Members at Large map; default cover banner; call sign missing from the profile header; the join-a-team AI prompt still describes the old path.

## 2. Help videos, one per step (Claude's suggestions, not decided)
- **One short video per finish-line step** (60–90 seconds each), recorded on a test account: 1 Make your account and call sign · 2 ZIP and County, State · 3 GitHub account and username (including the "Access is temporarily restricted" fix: VPN off, slider check) · 4 Find a team and Ask to join · 5 Accept GitHub's invitation · plus My Map.
- **Record the GitHub sign-up again** with a fresh test address (for example rr_tester2@blueprintliberty.com) so it's on video; the slider check and the restricted-access page are worth showing, since real members will hit them.
- Each video sits on its help page (help/ folder) and the matching finish-line step gets a "Watch how (1:10)" link.
- The comment-qualifying video is a cut of these (decided earlier).
- Record after the proof of concept passes, so screens don't change under the videos.

## 3. Members build their own county maps; James only verifies (Claude's suggestions, not decided)
**What a county map needs today (from .github/lots and .github/taxing):** the county's public parcel map service (ArcGIS layer URL and field names: PIN, acres, value, assessed, class, year), its property tax lookup page, the taxing districts and their mill levies for the year, and a SOURCES file citing each.
- **A "Map your county" AI guide** (prompts/map-a-county.md), same style as join-a-team.md: the member's own AI walks them through finding each item, one step at a time, with the Sedgwick entry as the worked example.
- **The member opens one pull request** adding their county to .github/lots/counties.json and .github/taxing/counties.json plus a SOURCES file. No code.
- **Automatic checks on the pull request:** the parcel service answers and has the named fields; a sample of 20 parcels loads; the levies add up to the county's published total; every number has a source link. The check posts a plain report on the PR.
- **James verifies:** reads the report, spot-checks three parcels against the county's own lookup, merges. The merge is the approval (same as new states and teams). Later a Verifier role can do it.
- **Credit:** the county team (or the member) is named as the map's maker on the county's map page.
- **Who can do it:** members of a county team, or a member at large starting their county (ties into "Start your county team").

## 4. Using James's OpenAI account to monitor the website (Claude's suggestions, not decided)
- **Safest shape: a scheduled GitHub Action** (daily, early morning) that fetches a short list of public pages on BlueprintLiberty.com (home, Find a team is members-only so not that, Team pages that are public, the registry feed, the plugin's health endpoint), checks them with plain rules first (page loads, no PHP error text, debt clock present, Team Sync version matches the latest release), and only then sends a short summary to the OpenAI API to write a plain-English morning note. The note goes into a GitHub issue (or the Saturday report), not email.
- **The OpenAI key** is stored as a GitHub Actions secret in a private repo, never in a page or a public repo (standing rule). A monthly spending limit is set in the OpenAI account.
- **Limited by design:** public pages only, read-only, no sign-in, no member data; it can't change anything on the site.
- **Other option:** a ChatGPT scheduled task that opens the public pages daily and reports. Easier to set up, but harder to keep consistent and it can't read the site's own health data. (Feature details UNVERIFIED; check OpenAI's current help pages before relying on it.)
- **Desktop app option (James asked 2026-12-27):** a small Windows app on James's PC that runs all the time (tray icon), part of his planned C# desktop app (Agentic Spinner / Lean Office Pro). Claude's notes:
  - **Good:** checks every 15 minutes instead of once a day; a tray alert the moment the site goes down; a live dashboard window (site up, plugin version, registry age, debt figure date, last morning note); can open the right admin page with one click.
  - **Weak spot:** when the PC is off, asleep, rebooting for updates or offline, nothing is watched, and that's often exactly when a problem would go unseen. James's PC is also his work machine (Windows 10 Home).
  - **Suggested shape: both.** The GitHub Action stays the backbone (runs in the cloud whether the PC is on or not, writes the morning note). The desktop app is the live window and alarm on top: it reads the Action's latest note from GitHub and runs its own quick checks while the PC is on.
  - **Key safety:** the OpenAI key on the PC lives in Windows Credential Manager (encrypted for James's Windows account), never in a file in a repo; the app checks public pages only, read-only, no sign-in, no passwords.
- **What it could watch:** site up and fast; plugin version vs latest release; registry feed fresh (under 2 hours old); debt figure updated in the last day; broken links on the main menu; new sign-ups count (only if the plugin exposes a count-only endpoint, no names).

## 4b. A desktop monitor on James's PC (James's idea, 2026-12-27; Claude's suggestions, not decided)
- **What it is:** a small Windows tray app (C#, part of James's combined desktop app plan) that checks the site every 15 minutes while the PC is on: site up and response time, PHP error text, plugin version vs latest GitHub release, registry feed age, debt figure age, main-menu links.
- **Alerts:** a Windows notification only when something changes from pass to fail (and when it recovers); a tray icon with a shape plus a word (check = OK, triangle = warning, X = down), never color alone.
- **The OpenAI part:** once a day, or on a failure, it sends the check results (never member data) to the OpenAI API for a plain-English note and can post it as a GitHub issue.
- **The key on the PC:** stored with Windows' own protected storage (Credential Manager / DPAPI), never in a file in a repo, with a monthly cap set in the OpenAI account.
- **The gap:** when the PC is off or asleep, nothing watches. Suggest keeping a **GitHub Action as the floor** (once or twice a day, plain checks) so an outage overnight still gets logged, with the desktop app as the fast layer while James is at the PC.
- **Read-only:** public pages only, no sign-in, can't change the site.

## Decisions
- **2026-12-27, James (A, still brainstorming):** Monitoring = **plain checks first, then a short note written with James's OpenAI API key**. James adds: **it could be a desktop application that runs continuously unless his PC goes down** (see section 4b).

## Open questions
1. (Decided: plain checks plus an OpenAI-written note.) Where it runs: desktop app only, GitHub Action only, or both (desktop app fast layer, Action as the floor)?
2. Finish the onboarding proof of concept next, before help videos and county maps?
3. County maps: who may submit one (county team members only, or any member)?
4. Help videos: one per finish-line step, recorded on a fresh test account after the proof of concept?
