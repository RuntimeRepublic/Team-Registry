# Member Profile Page Brainstorm

**Status:** Brainstorm. Nothing is decided yet except James's three layout asks (2026-12-27).
**What it is:** the member profile page, for example /members/newguy/, redesigned so a new member always knows the next step.
**Mission:** turn a new sign-up into a full team member, with the national debt clock as the reason why.

## Layout, top to bottom (James, 2026-12-27)
1. Cover image and profile photo box (as now).
2. **Debt clock:** one thin line, ticking.
3. **Icon bar:** training, help and group alert messages.
4. Profile box (Profile · My Map · Groups · Invitations · Settings, as now).
5. **Finish line at the bottom:** the steps to become a full member of at least one team. Two more teams (three in all) are the stretch goals.

## 1. Debt clock (Claude's notes, not decided)
- A strip about 28 px tall, navy, with gold digits: "U.S. national debt $40,9xx,xxx,xxx,xxx" plus a small "estimate" label and the source date.
- **Honesty:** Treasury publishes the debt once a day (Debt to the Penny). A ticking clock is an estimate: it starts from the latest official number and adds the recent average rate per second. The label says so, with a link to the Treasury source.
- **Privacy rule (no outside requests from the page):** the plugin fetches Treasury's number once a day on the server and puts it into the page. The visitor's browser calls no one.
- Readers who turn on "reduce motion" see the number update once a minute instead of ticking.
- See also claude/FairTax-and-Debt-Clock-Brainstorm.md.

## 2. Icon bar (Claude's draft, not decided)
| Icon | Opens | Built on |
|---|---|---|
| Train | Next RRU lesson, How to Train Your AI | Existing pages |
| Help | The help video and how-tos | Help video (script draft 1) |
| Alerts | Group alert messages, with a count badge (a number, not a color) | BuddyPress notifications (existing) |
| Next step | Jumps to the finish line below | New |
- Same style as the header: outline icons, a word under each, a gold block on the open one. Two rows of two on phones.

## 3. Finish line (Claude's draft, not decided)
Steps, each shown with ✔ or ○ plus "N of 5" (shape and number, never color alone):
1. Account made ✔
2. ZIP and County, State ✔
3. Call sign ✔
4. Call sign approved in Team-Registry (the GitHub record)
5. **On one team's roster: the finish line**
- Stretch: second team ✦, third team ✦✦.
- Each open step has one button that says exactly what to do next.
- **Conflict to settle:** the 2026-12-25 rule says a full Team member needs a call sign in Team-Registry **and** a place on a roster, both done on GitHub. Average users (like Frank) may stall at GitHub.

## Found during the NewGuy test (2026-12-27)
- The profile page shows the essay Table of Contents and the newsletter sidebar. The TOC lists "1.2.1." with no text (an empty heading). Hide both on member pages; this is already on the Automation list for the register page.

## Decisions
- **2026-12-27, James:** Finish line at the bottom (one team = finish, three teams = stretch); icon bar above the Profile box for training, help and group alerts; a thin ticking national debt clock between the image box and the icon bar.

## Open questions
1. What counts as "on a team" for the finish line: site request with admin approval and a bot writing GitHub, the member doing GitHub steps, or joining the site group?
2. Icon bar: are the four icons right?
3. Debt clock: label it "estimate", or tick from the daily figure only?
4. Can a member at large see the finish line before they have a call sign?

## GitHub username: bookmarked and in focus until it's added (James, NewGuy walkthrough 2026-12-27)
- **Found:** the GitHub username box sat at the very end of My Districts, below 15 district boxes. Moving it to Base, right under ZIP code, is built (Team Sync 0.28.2, draft PR #52).
- **James's ask:** the GitHub step should be bookmarked and stay the focus until the member adds it.
- **Claude's suggestions (not decided):**
  - **Next step icon points at it:** while the GitHub username is empty (and account, place and call sign are done), Next step reads "Add GitHub" and opens Profile > Edit straight at the GitHub box (#github), not the finish line.
  - **A gold focus banner** across the top of every member page (profile, groups, My Map) until it's filled: "One step left before you can join a team: add your GitHub username. [Add it now] [I need a GitHub account]". It can't be closed, only finished. It stays off on the edit page itself.
  - **The edit page opens on the box:** the box gets a gold outline, the page scrolls to it, the cursor sits in it, and a one-line hint: "Your GitHub username, for example NewGuy-RR. Not your email." Other fields stay usable.
  - **Checked on save:** letters, digits and single hyphens only, up to 39 characters (GitHub's rule); a bad value gets a plain message instead of being saved silently.
  - **Optional: check it exists** on GitHub (server side, public profile lookup) and say "Found: NewGuy-RR" or "No GitHub account by that name."
  - **Ask to join stays locked** until it's filled, since the GitHub invitation needs it (already decided: GitHub account mandatory).

