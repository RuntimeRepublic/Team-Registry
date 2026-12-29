# Member Dashboard ("Needs you") and Write Your Officials Brainstorm

**Status:** Brainstorm, started 2026-12-27. Decided: what counts as "needs you" (A); Members at Large map.
**What it is:** the member profile as the first of a series of dashboards: it sends the member straight to the groups that need them, and to a page for writing their office holders.
**Related:** claude/Profile-Page-Brainstorm.md (debt clock, icon bar, finish line), claude/Letter-Back-Dashboard-Brainstorm.md, claude/Open-Letters-Plan.md, claude/Team-Posts-and-Watch-Teams-Brainstorm.md.

## James's asks (2026-12-27)
1. From the profile, a quick way to go to the groups that need the member to review something or finish a task.
2. Each group page has a **"Next group that needs you"** link, so the member can work down the list one group at a time.
3. Signing in takes the member to their profile. The profile is the starting dashboard in a series of dashboards.
4. A page to write office holders.

## 1–2. "Needs you" list and Next group (Claude's suggestions, not decided)
- **On the profile:** a "Needs you" card under the icon bar (or the icon bar's Next step opens it): one row per group with a count and the reason, most urgent first. Example: "Team Sedgwick County · 2 posts to check · 1 task due Sat".
- **What could count as "needs you":**
  - unread BuddyPress notifications from that group (exists today);
  - open "Post:" pull requests on the team's repo that need a second member's check, not written by this member (the clearing house, Team Posts v1);
  - GitHub cards (issues) assigned to the member's GitHub username;
  - the weekly team check-in not filed yet (Saturday);
  - a request to join waiting for this member, when they're a team admin (Profile Page step 2).
- **On each group page:** a bar at the top: "Next group that needs you: Team Kansas (3) →", and "You're caught up" when the list is empty. The order is the same as the profile list, so the member works through it in order.
- **Data:** GitHub counts come from the Team-Registry bot (hourly feed), never from the member's browser calling GitHub. No new personal data: counts only, shown only to that member.
- **Shapes and words, never color alone** (James is colorblind): a number badge and a word.

## 3. Sign-in goes to the profile (Claude's notes)
- WordPress's login_redirect filter sends every member to /members/<call sign>/ after sign-in, unless they were on their way to a specific page (for example a link in an email), which is kept.
- Admins: also land on their profile; the toolbar still reaches the dashboard. (Option: admins keep wp-admin.)
- Series of dashboards (suggested order, not decided): 1 Me (profile), 2 My teams, 3 My county / My Map, 4 My officials (letters and replies), 5 My money (Liberty Watch, later).

## 4. Write your officials page (Claude's notes)
Much is already decided in the letters docs:
- One issue per letter; sent as an individual; the member's own AI writes it, never copying another member's wording (civic-letters).
- **Website letter maker decided Dec 25:** build it for Rep. Estes only first, on an unpublished draft page; the letter and its back page (staff "Dashboard at a Glance" with score bars and the bill's count: better / no change / worse) are built **in the member's browser** and saved as a PDF; nothing typed is sent or saved by the site.
- Open conflict from Dec 25: James wants name and address saved so several letters are easy, while the site's rule is that the address is never stored. Suggest saving it **in the member's own browser only** (like the My Map home point).
- New for the dashboard: the page lists **the member's own officials**, from My Districts (Only Me), with one "Write" button each; and a "Letters" list (sent / reply received) from the Team-America letters log.

## 4b. Is "Write your officials" its own work surface? (James asked 2026-12-27; Claude's suggestions, not decided)
- **Two parts:**
  1. **"My Officials" tab on the profile** (Dashboard 4, built like the My Map tab): the member's officials from My Districts, a Write button for each, and their letters list (sent, reply received, days waiting) from the Team-America letters log.
  2. **The work surface itself**, a separate full-width page (for example /write/estes/), treated as a tool page: one column, no TOC, no newsletter column, no distractions.
- **Work surface layout:** a step bar across the top (1 Pick an issue · 2 Draft with your AI · 3 Paste your letter · 4 Preview front and back · 5 Save as PDF · 6 Mark as sent), the letter on the left and the staff "Dashboard at a Glance" back page on the right; on a phone the two stack.
- **Step 2** is a copy box with the AI prompt that names the exact repo files (Dec 25 rule), so the member's own AI writes the letter.
- **Privacy:** everything is built in the member's browser; nothing typed is sent or saved by the site. Name and address, if saved, stay in that browser only (open question 5).
- **While it's a draft:** only admins can open it (like the header's Preview mode), so James can test it on Rep. Estes before members see it.
- **Step 6 "Mark as sent"** opens the GitHub card for the letter (date sent, envelope photo), which feeds the letters log and the "Needs you" counts (a reply arriving could show there too).

## 4c. Icon bar: My Officials and a Next step that changes (James asked 2026-12-27; Claude's suggestions, not decided)
- **James's ask:** add an icon to the profile icon bar (Train · Help · Alerts · Next step), and/or the Next step moves from joining a group to the joining and to-do tasks of each group the member volunteers for; plus My Officials.
- **Suggested bar:** Train · Help · Alerts · **Next step** · **My Officials** (5 icons; one row of 5 on a phone, each about 70 px wide, a word under every icon).
- **Next step changes with the member:**
  - Not on a team yet: "Join a team" with "3 of 5", jumping to the finish line.
  - On a team: "Needs you" with the number badge, jumping to the Needs-you card (posts to check, cards, the Saturday check-in, join requests).
  - Nothing waiting: "Caught up" with a check mark.
- **Alerts vs Needs you:** Alerts stays the site's own notifications (messages, mentions); Needs you counts work. A group notification that is also a task counts once, in Needs you.
- **My Officials** opens the My Officials profile tab (the member's officials and letters list), which opens the Write work surface.
- Icon for My Officials: a capitol dome or an envelope; outline style like the others.

## 4d. The Train icon (James, NewGuy walkthrough 2026-12-27; Claude's suggestions, not decided)
- **Found:** Train opens How to Train Your AI. James: "very powerful, but overwhelming and not too useful." He wants to limit what's shown (for example only the 14 AGCL control tiles box) and walk the member through it by clicking each point.
- **Suggested: Train opens a short guided path, not the full page.**
  - **Lesson 1, the 15-minute first job** (already built in Team-Registry PR #43, not merged): check one fact with your AI, log it, see it on your team page.
  - **Lesson 2, the 14 controls, one tile at a time:** only the tiles box shows. The member taps a tile, reads its card (the rule, today's grade, the AGCL grade, a witness and the Scripture, which the page already has), and moves on with Next / Back. Progress shows as "4 of 14" with filled and hollow marks, saved in the member's browser only.
  - **Lesson 3, your governments at a glance:** one government card at a time (Federal, Kansas, Sedgwick County), one bar at a time.
  - At the end of each lesson: "See the full page" opens How to Train Your AI for members who want everything.
- **Keep the full page** as is for experienced members and for linking from essays.
- **Ties in:** finishing a lesson can tick an item on the finish line later, and Lesson 1 is the same first job the team guide uses.
- **Also:** PR #43 uses version 0.26.0, already shipped; it needs its version bumped and rebased before merging.

### Lesson 2 layout (James, 2026-12-27: lands on 000, 14 icons at the top, AI tip, quiz at the bottom; layout is Claude's draft)
Top to bottom, one column (tool page):
1. **Lesson header:** "Lesson 2 of 3 · The 14 AGCL controls" and progress "1 of 14 seen" (filled and hollow marks).
2. **The 14 icons across the top:** 000, 00A … 00M as small tiles in one strip (two rows of 7 on a phone). Each tile shows its code and a mark: hollow = not opened yet, filled = opened. The open one has a gold block. Any tile can be tapped in any order.
3. **The control card** (lands on **000 Scripture Chief**): the rule in one line; today's federal grade (✕ FAIL / ◐ WARN / ✓ PASS, shape plus word); what it means in plain words; the witness and the Scripture; Back · Next buttons.
4. **"Try it with your AI" tip box** under the card: a copy box with a prompt, for example: "Read the AGCL Control Documents (github.com/RuntimeRepublic/AGCL-Control-Documents), CONTROL 000 first. Then read H.R. 25 (the FairTax Act) on govinfo.gov. Rate H.R. 25 against this control: pass, warn or fail, with the exact line it rests on and your sources. Say UNVERIFIED for anything you can't open." The prompt names the control on screen, so it changes as the member moves tile to tile.
5. **Quiz at the bottom** (format open): unlocks after all 14 are opened; answers checked in the browser; nothing saved on the site.
6. **Finish:** "See the full page" (How to Train Your AI) and "Next lesson: your governments at a glance".

## 4e. The Help icon: a help center with categories (James, NewGuy walkthrough 2026-12-27)
- **Found:** Help opens the Members at Large group page (the "Join a team" guide). James wants 3 or more general categories, each with child pages:
  1. **AI**, then one child per AI: Claude, ChatGPT, Grok, and others.
  2. **Citizens' guide to basic liberty, and thinking beyond a written constitution** (Runtime Republic).
  3. **How to register your group and have your group's website work like this one** (Lean Office Pro LLC).
  4. Others to be added later.
- **Claude's suggestions (not decided):**
  - **Layout:** a Help page with a search box on top, then the categories as folding sections (tap to open), each child as a short page: one task, a few steps, a screenshot, and an "Ask your AI" copy box. Breadcrumb at the top of each child (Help › AI › Claude) and Back / Next between siblings.
  - **AI children (each the same shape):** set up a free account; connect it to GitHub (where the AI can); paste a team prompt; what to do when it can't open a link (paste the page); its limits. Suggested starting list: Claude, ChatGPT, Grok, Gemini, Copilot.
  - **Citizens' guide children:** what liberty means in the AGCL (the 14 controls, Lesson 2), why a written constitution isn't enough (runtime: rules that run and are checked), the Async Convention, how to check a claim against a control.
  - **Register your group children (Lean Office Pro LLC):** what you get (team registry, map, call signs, GitHub repo), what it costs, how to start; labeled clearly as a Lean Office Pro LLC service so readers can tell the business from the movement.
  - **Where the text lives:** James's rule is nothing on WordPress that isn't in GitHub, so each help page could be a Markdown file in a help/ folder that the plugin shows, changed by pull request.
- **More categories (James, 2026-12-27):**
  - **Why all three levels of government hit your bottom line every week** (two reasons; Claude's draft, to verify with sources before publishing):
    1. **Every week you pay all three.** Federal income and payroll tax come out of each paycheck; Kansas takes state income tax and a 6.5% state sales tax on most purchases; your county and city add local sales tax and the property tax built into your mortgage or rent. (Rates to cite from KDOR and the county; UNVERIFIED here.)
    2. **The property tax problem is local, state and national at once.** Local boards set the mill levies (city, county, school district); state law sets how homes are assessed (11.5% of value, K.S.A. 79-1439) and the statewide 20-mill school levy and its $75,000 exemption (K.S.A. 79-201x); and national policy drives inflation, which pushes appraisals up, so the bill rises even when no one votes for a higher rate. Fixing it takes a team at each level.
  - **How to start a team on this system:** pick the level and place; check the Teams menu that no team exists; open a team.json pull request in Team-Registry (the merge is the approval); the site creates the group by itself; invite members; set the team goal and status.
  - **Onboarding a new state** (James: at least one member has to be on a team at each level, like James: Team America, Team Kansas, Team Sedgwick County): 1) the founder is a member of a national team; 2) opens the state team file (state hub repo, like the Kansas-Property-Tax hub); 3) opens the first county team; 4) loads the state's map data (Census district layers, county mill levies, a SOURCES file like Sedgwick's); 5) the state shows on the Members at Large map and the Teams menu.
- **Also found on the Members at Large page:**
  - The membership list shows a third account named **"James Hodges"**, a real name, on a public page; the site's rule is call signs only. Needs a call sign or removal from the public list.
  - The "Join a team" guide still says to get the call sign approved in Team-Registry/members; call signs are now picked at sign-up (0.24.0). The text needs updating to the new flow (finish line, Ask to join, GitHub invitation).

## 4f. Help opens a page for the member's own state and county (James, 2026-12-27)
- **James's ask:** the Help icon loads a page based on the member's state and county. If the state isn't active, it shows a page explaining why this member needs to be the one to start it, a good way to get them using their AI to onboard the state. It must be verified by an admin. James wants help understanding how WordPress does roles.
- **Claude's suggestions (not decided):**
  - **Which page:** from the member's County, State box (or ZIP). Three cases:
    1. **State and county active:** "Help for Sedgwick County, Kansas": your county team, your state team, the county's tax sources, who to ask (team admins by call sign), then the general help categories.
    2. **State active, county not:** the state page plus "Start your county team" (the how-to-start-a-team steps).
    3. **State not active:** "Be the first in [State]": why it takes one person per state; what the first person does (the onboarding steps); an AI copy box that walks them through it ("Read Team-Registry/prompts/start-a-state.md and lead me one step at a time"); "an admin checks every new state before it goes live."
  - **Active** = the registry has a state team for that state (and a county team for the county).
  - **Admin check:** the new state's team file comes in as a pull request; an admin (James for now) reviews and merges it; the merge is the approval, and the site then creates the group and lists the state. Optional: a "Verified" badge on the state page once merged.

### WordPress roles, in plain words (Claude's notes)
- **Site roles** (built in): Administrator (everything), Editor (all posts and pages), Author (own posts), Contributor (drafts only), Subscriber (profile only). Each role is a bundle of **capabilities** (permissions), and plugins can add new roles or capabilities. New sign-ups here get **Subscriber**.
- **BuddyPress group roles** are separate and per group: Organizer (admin), Moderator, Member. One person can be a Subscriber on the site and the Organizer of one team.
- **Member types** (our own, from 0.16.0): Member at large / Team member (later Lapsed). They label people; they don't grant site permissions by themselves; the plugin reads them.
- **Suggested setup:** keep site roles simple (James Administrator, everyone else Subscriber); team authority comes from BuddyPress group roles, copied from each team file's admins on GitHub; add one **custom capability**, for example "Verify new teams," given to a small **Verifier** role (or only Administrators at first), so others can help approve states later without full admin power.

## 4g. Comments are for members (James, 2026-12-27)
- **Done 2026-12-27 ~11:42:** Settings → Discussion → "Users must be registered and logged in to comment" turned on and saved; SG cache purged. Checked signed out on Jethronic Budgeting: "You must be logged in to post a comment." "Comment author must have a previously approved comment" was already on (a member's first comment waits for approval).
- The 3 older visitor comments stay; their emails and IP addresses show only to admins.
- **James's ask:** anyone who wants to comment is shown **a video on how to qualify to leave a comment**.
- **Claude's suggestions (not decided):** replace the "You must be logged in" line (WordPress's comment-form text, changeable from the plugin) with a short box: a 60–90 second video ("How to join the conversation": sign up, confirm your email, pick a call sign, comment), plus Join and Log in buttons. The video can be a cut of the help video (claude/Help-Video-How-To-Join-Script-Draft-1.md). Lapsed accounts see the same box with "Restart" in place of Join.
- **Also:** the "James" admin account (user 2) was deleted 2026-12-27; users now Longbow (Administrator) and NewGuy (Subscriber).

## 4h. Members can reach the WordPress back office (NewGuy walkthrough, 2026-12-27)
- **Found:** NewGuy (Subscriber) can open /wp-admin: the WordPress **Profile** screen (Nickname, First Name, Last Name, display name, admin color schemes, "Show Toolbar", an Elementor AI switch, email) and a **Dashboard** with the Elementor Overview box (Elementor and Elementor Pro version numbers, "Recently Edited" post titles, Elementor news), Activity (recently published posts) and Recent Comments (commenter names).
- **Why:** every WordPress account, even a Subscriber, gets a basic back office (Dashboard and Profile) unless a plugin turns it off. Elementor adds its own boxes there for everyone.
- **Problems:** it isn't the member's dashboard (that's the profile page); it shows software version numbers (handy to attackers); the First and Last Name boxes invite a real name, against the call-sign rule; the black WordPress toolbar on the public site comes from the same "Show Toolbar" setting.
- **Claude's suggestions (not decided):** members never see /wp-admin: anyone who can't write posts is sent to their profile page (the site's dashboard); password and email changes use the profile's Settings tab (BuddyPress, already there); the black toolbar is hidden for members (the site header's Me menu does the same job); Elementor AI off for members. Admins keep everything. Built in the plugin, together with sign-in-to-profile.

## 5. A map on the Members at Large group (James asked 2026-12-27; Claude's suggestions, not decided)
**James's ask:** the Members at Large group needs a map, which needs at least the member's ZIP code. Members at large as white dots?

**What exists (Team Sync 0.14.0–0.25.0):**
- ZIP code: required at sign-up, 5 digits, visibility Only Me.
- County, State: optional box at sign-up (0.25.0).
- Member dots (0.25.0): white dots already count website users who aren't on a team, **by county, no names**, on team maps for signed-in team members. Pins sit at county centers only (privacy rule).

**Suggestions:**
- **Yes: members at large are white dots,** one per county, with the count beside it ("3"). Same map component as the team maps, so it costs little.
- **Where the county comes from:** the County, State box when filled; otherwise the ZIP code, looked up in the Census ZIP-to-county relationship file, bundled with the plugin (no outside call). A ZIP that crosses county lines goes to the county with most of its homes.
- **Who sees it:** the group page is public, so the public sees county counts only, as everywhere else. No names, no call signs, no ZIPs on this map.
- **Small counts:** a county with 1 or 2 members could point to a person in a small rural county. Suggest showing "1–2" (or a hollow dot) until a county has 3.
- **What else is on the map:** team members as their own dots (blue or gold with a number) beside the white ones, so a member at large sees where teams already are and which county has none. Counties with no one stay blank.
- **Use:** a "Start a county team" link on any county with 3 or more members at large and no team.

## Decisions
- **2026-12-27, James:** **Team members stay in the Members at Large group** after joining a team; the Members at Large map needs them there (white dots and active dots together).
- **2026-12-27, James (A):** **Members are kept out of the WordPress back office.** Anyone who can't write posts is sent to their profile; password and email go through the profile's Settings tab; the black toolbar is hidden for members; admins keep everything. Built in Team Sync 0.28.0 (PR #50) with sign-in to profile and drawn finish-line marks.
- **2026-12-27, James (A):** The comment-qualifying video is **a short cut of the help video, on its own page** ("How to join the conversation"), linked from the comment box.
- **2026-12-27, James (A):** **Administrators only** verify new states for now; a **Verifier** role (one permission: verify new teams) is ready to give out later. **A member in a state with no team yet (Frank, Hawaii) gets limited, state-less Help until someone onboards his state, and that never stops him from joining a national team.**
- **2026-12-27, James (A):** Help pages are **Markdown files in a help/ folder on GitHub, shown on the site by the plugin**, changed by pull request. Categories added: why all three levels of government hit your bottom line weekly (example: property tax is a local, state and national problem); how to start a team; onboarding a new state (at least one member on a team at each level).
- **2026-12-27, James (A):** Lesson 2 quiz = **one check question on each control card**, plus a **5-question final quiz** once all 14 are seen. Answers checked in the browser; nothing saved on the site.
- **2026-12-27, James (A + details):** Train opens the **guided path** (Lesson 1 first job, Lesson 2 the 14 controls, Lesson 3 governments at a glance). Lesson 2 **lands on 000**, with **the 14 control icons across the top** so any can be clicked; a **tip to use your own AI** (for example research H.R. 25 and review it against the control documents); **a quiz at the bottom**.
- **2026-12-27, James (A):** Icon bar becomes **Train · Help · Alerts · Next step · My Officials**; **Next step changes**: "Join a team" (with N of 5) → "Needs you" (number badge) → "Caught up".
- **2026-12-27, James (A):** Writing to officials = a **"My Officials" profile tab that opens a separate full-width work surface** (step bar; letter left, back page right; built in the browser; admins only while a draft).
- **2026-12-27, James (A, for now):** The first Write page covers **Rep. Estes only**, on an unpublished draft page (keeps the Dec 25 plan); then it opens to each member's officials from My Districts.
- **2026-12-27, James (A):** **Everyone, admins included, lands on their profile after signing in** (a link they were following is kept). The toolbar still reaches wp-admin.
- **2026-12-27, James (A):** The "Needs you" list is **its own card right under the icon bar**, and the **Next step icon carries a number badge** with the total.
- **2026-12-27, James (A + map details):** Members at Large map: small counties show **"1–2" with a hollow dot until 3**, then the exact count. Each dot shows the **white dot count first, then the active dot counts** (counts for each dot type). The map **centers on the member's county**, with a **zoom-out to the state**; the whole-U.S. view shows counts for each dot type. **Clutter is okay:** hovering over a state lists that state's counts below the map.
- **2026-12-27, James (A):** "Needs you" counts every source that applies: unread group notifications, Post PRs waiting for a second member's check, GitHub cards assigned to the member, the Saturday check-in if not filed, and join requests waiting on a team admin.

## Open questions
1. (Decided: all sources, A.)
6. (Decided: see Decisions; county from County, State, else ZIP.)
2. (Decided: own card under the icon bar, badge on Next step.)
3. (Decided: profile for everyone.)
4. (Decided: Estes only for now.)
7. (Decided: profile tab + separate work surface.)
8. (Decided: 5 icons; Next step changes.)
5. Name and address for letters: saved in the browser only, or not saved?
9. (Decided: guided path; see Decisions.)
10. (Decided: one check per card + 5-question final quiz.)
11. (Decided: GitHub help/ folder.)
13. Three-level rule: only the founder of a new state needs a team at each level (national, state, county), or every member, with the stretch goals becoming the three levels?
12. (Done: the "James Hodges" admin account was deleted, 2026-12-27.)
15. (Decided: cut of the help video, on a page.)
16. (Decided: members kept out; PR #50.)
14. (Decided: Administrators only for now; Verifier role later.)
