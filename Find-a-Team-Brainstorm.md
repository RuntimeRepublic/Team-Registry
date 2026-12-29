# Find a Team Brainstorm

**Status:** First build in Team Sync 0.30.0 (PR #54, 2026-12-27). Still to build: invite codes and preloaded teams for recruits, the Allies line.
**What it is:** the list a member sees when they click Next step → Join a team: the open teams they can ask to join, in a set order, with Ask to join on each row.
**Mission:** get every new member onto a team fast, starting with the national FairTax team, and make the AGCL 10-point plan the map of where teams are needed.
**Related:** claude/Profile-Page-Brainstorm.md (finish line, Ask to join), claude/Member-Dashboard-Brainstorm.md, claude/AGCL-Complete-Bill-List.md.

## James's asks (2026-12-27)
1. Open teams organized by **all 10 AGCL points**.
2. Order: **the national FairTax team first**, then the other **national** teams in AGCL point order; then **state** teams in the same order; **local** teams at the bottom.
3. **Full teams are not shown** here.
4. Think about **outside groups** like the National FairTax group (FairTax.org) and the National Taxpayers Union, and **H-1B visa** groups.
5. **A way to find a team.**
6. **Invited by email:** a new recruit's list comes **preloaded with the teams they need to join to be with the inviter**.

## The 10 points (from AGCL-Complete-Bill-List.md, plan/01–10)
01 FairTax (H.R. 25) · 02 Revenue Sharing · 03 Constitutional Money · 04 Social Security Gold Lockbox · 05 R72, Clawback and Enumerated Credit · 06 Labor Sovereignty (work visas, H-1B) · 07 No CBDC and Blockchain Accountability · 08 National Jury Reform · 09 National Debt Elimination · 10 American Health Freedom. Subjects outside the 10 points use 11 and up (same rule as the video folders, S6).

## 1. Order of the list (Claude's draft, not decided)
- **Sort key:** level first (national → state → county → city and school), then AGCL point (01 → 10, then 11+), then teams with the fewest open seats last.
- **National FairTax first** comes out of that rule by itself: Team America is national, Point 01.
- **"For you" inside each level:** state and local teams show only for the member's own state and county (from the private County, State box). Frank in Hawaii sees national teams, then "No Hawaii team yet: be the first" (the state onboarding help).
- **Each team needs one new field** in its team.json: `"agcl_point": 1` (number 1–10, or 11+ for others). Today's teams would be: Team America 01; Kansas Tax Watch 01 or 02; Team Kansas (property tax) 02; Team Sedgwick County 02; Kansas Budget Watch 05; Kansas Federal–State Watch, Commerce–Local Watch: to set. (Claude's guesses; James sets them.)

## 2. A row for every point, even with no team (Claude's suggestion)
- At the national level, **all 10 points always show**. A point with an open team shows the team; a point with no team shows **"No Point 03 team yet: start one"** (the how-to-start-a-team help, admin verifies, like a new state).
- This turns the list into the movement's to-do list: anyone can see which points have no team.
- State and local levels show only points that have a team, so the list stays short.

## 3. Full and closed teams (James: not shown)
- **Full** = seats filled reach the team's cap (Team America: 9 members, per its rules; registry cap 13 for others). Hidden from this list.
- If every team for a point is full, the row says **"Point 01 teams are full: start the next FairTax team"**, so a full team never dead-ends a member. Suggest new teams for the same point be named in series (Team America 2, or by region).
- Teams marked closed or paused in the registry (status) are hidden too.

## 4. What each row shows
Name · level and place · AGCL point (number and short name) · goal (one line) · seats (for example 1 of 9) · days left · **Ask to join** or Request sent. Shapes and words, never color alone.

## 5. Outside groups (James's ask; Claude's suggestions, not decided)
- **They aren't Runtime Republic teams**, so they shouldn't sit in the same list as if members could ask to join them here. Suggest a separate **"Allies working on this point"** line under each point: name, one-line purpose, link to their own site, and a label **"Outside group: not part of Runtime Republic."**
- Examples to verify before listing (UNVERIFIED here): Americans For Fair Taxation, FairTax.org (Point 01); National Taxpayers Union, ntu.org (Points 01, 05, 09); groups working on H-1B and work visas (Point 06), for example U.S. Tech Workers (name and site to check).
- **Rule for listing an ally (decided 2026-12-27):** the group agrees with at least one AGCL control document, shown by a quoted line from its own site naming the match; listing is not an endorsement. Communist groups never qualify. Kept in a public allies file in Team-Registry, changed by pull request.
- **Two-way option:** an ally's local chapter can register a Runtime Republic team (the Lean Office Pro LLC "register your group" service), and then it shows as a team.
- **Point 06 note:** James's position is that Point 06 rests on a constitutional amendment barring work-visa programs. Allies on H-1B may want reform rather than repeal; the allies line should quote each group's own position so members can tell.

## 6. Preloaded teams for invited recruits (James's ask; Claude's draft, not decided)
- **Invitation link:** an active member's invite carries a code (no names in the link), for example blueprintliberty.com/join/?by=Q7K2.
- **At sign-up:** the recruit sees "Invited by Longbow" and their Find a team list opens with a pinned box: **"Join Longbow's teams"**, listing the inviter's teams that the recruit can join:
  - the inviter's **national** teams, always;
  - the inviter's **state and county** teams only if the recruit lives in the same state or county (from their County, State box); otherwise their own state and county teams in the same AGCL points.
- **One click:** "Ask to join all of these." Because one request at a time is today's rule, suggest the inviter's teams be the exception: a recruit may have several requests open when they all come from the invitation.
- **Inviter vouches:** the request is tagged "Invited by Longbow", so the team admin knows who brought them. Optional: if the inviter is that team's admin, the invitation itself is the approval.
- **Full team:** the pinned box says so and offers the next team on the same point.
- **Privacy:** the recruit sees the inviter's call sign only; the code maps to the inviter on the server.

## 7. A way to find a team (James's ask)
- **Find a team tab** on the profile (decided), opened by Next step.
- **Filters on the tab:** level (National · My state · My county) and AGCL point (01–10). Default: everything, in the order above.
- **Search box** for a team name or topic word (FairTax, jury, CBDC).
- **Public Teams page later:** the same list without the "for you" part, for visitors (Sign up to join).

## 8. Sort by control documents, not AGCL points (James, 2026-12-27; Claude's suggestions, not decided)
**James's ask:** organize teams by the **AGCL, NBBF and NBEF control documents** instead of the 10 AGCL points. (This replaces sections 1–2's point-based sort; the 10-point answers above stay on record but are superseded once this is decided.)

**The control documents (read 2026-12-27 from the three public repos):**
- **AGCL (14):** 000 Scripture Chief · 00A Authority and Expiration · 00B Signal and Non-Interference · 00C Property Rights and Pooling · 00D Exit and Disengagement · 00E Debt and Intergenerational Liability · 00F Uncertainty and Black-Swan Stress · 00G Transparency and Public Ledger · 00H Constitutional Compatibility · 00I Enforcement and Remedy · 00J System Amendment and Version · 00K Citizen Supremacy and Border Integrity · 00L Smoke Test and Citizen Trigger · 00M Lesser Magistrate and Interposition.
- **NBBF (14):** 00 Control · 01 Node Ontology · 02 Definitions and Terms · 03 Republican Government Model · 04 System Structure Model · 05 Authority Review and Reauthorization Cycle · 06 Cost and Value Model · 07 Audit and Performance Standards · 08 Exit, Clawback and Recovery · 09 Legacy and Sealed Nodes · 10 Legislative Decision Interface · 11 Public Transparency API and Publishing · 12 Competitive Node Procurement · 13 Hermeneutical System. (NBBF also carries copies of AGCL 00B, 00C and 00D.)
- **NBEF (1 adopted):** 00 NBEF Root Control. Two more are only PROPOSED (Hermeneutical System, Node); they shouldn't anchor teams until adopted.

**How it could work:**
- Each team names **one primary control** (where it shows in the list) and **up to two more** it also serves (shown as tags on the row, and used by the filters).
- **Order:** level (national → state → county → local), then framework (AGCL → NBBF → NBEF), then control number. **Pinned exception:** the national FairTax team stays first (James's earlier rule).
- **Empty controls:** at the national level every control shows, with "No team yet: start one" (James's A on all-points-show, carried over), but each framework folds into one line ("AGCL: 3 of 14 controls have a team") that opens to the full list, so a phone screen isn't 29 rows of "no team yet."
- **Allies line** fits the same frame: James's rule is an outside group must agree with at least one control document, so it shows under the control(s) it agrees with.
- **Filters:** Level · Framework · Control.
- **Field in team.json:** `"controls": ["AGCL-00G", "NBBF-11"]`, first one primary.

**Suggested primary controls for today's teams (Claude's guesses from titles and goals; UNVERIFIED against the control text, James decides):**
| Team | Primary | Also |
|---|---|---|
| Team America (FairTax, national) | AGCL 00G Transparency (every tax on the receipt) | AGCL 00C, 00E |
| Team Kansas (end property tax) | AGCL 00C Property Rights and Pooling | AGCL 00D |
| Kansas Tax Watch | AGCL 00H Constitutional Compatibility (taxes must be authorized, no hidden taxes) | AGCL 00G |
| Kansas Budget and Money Watch | NBBF 05 Authority Review and Reauthorization | NBBF 06, 07 |
| Kansas Commerce and Local Watch | AGCL 00B Signal and Non-Interference (no picking winners) | NBBF 12 |
| Kansas Federal and State Watch | AGCL 00M Lesser Magistrate and Interposition | AGCL 00H |
| Team Sedgwick County (who taxes your lot) | AGCL 00G Transparency and Public Ledger | NBBF 11 |

## 9. Teams listed by the controls they work toward; the Runtime bar (James, 2026-12-27)
**James's asks:** a team serves **more than one control, almost always**; members can **search by checking boxes for controls**; teams are **listed by the controls they work toward**, especially the **Runtime Republic** idea that government runs like a software program (one opportunity to tax, one to spend it correctly, clawback if they fail). Each group needs a **dashboard bar that shows at a glance how its work fits the whole system**. A team can back **H.R. 25 and other control documents**, and can support **any bill**. Members need **honest signals** to decide whether to join.

**Claude's suggestions (not decided):**
- **Controls, many per team:** team.json gets `"controls": [...]` with no fixed limit (supersedes "one primary plus two tags"). The list shows a team under **every** control it works toward; the row shows the control codes as small tags (Charlie C14, Golf, Hotel H13).
- **Check-box search:** a panel of control check boxes grouped by framework (AGCL 14, NBBF 14, NBEF 1), plus the team-name search box. Ticking Charlie and Alpha shows teams working on either (a toggle for "all ticked").
- **Bills on a team:** team.json also gets `"bills": [{ "id": "H.R. 25", "controls": {...} }]`. A team can back H.R. 25 **and** list other controls it works on beyond the bill. Each bill carries its own control rating (below), so the row can say "Backs H.R. 25 (strong on the tax side; silent on spending)."

### The Runtime bar (one per team, on its row and at the top of its page)
The Runtime Republic loop as five stages, left to right, each a shape with a word (never color alone):
1. **Tax once** (Charlie C14 One Tax, One Bite; Hotel H13 One Class of Taxpayer)
2. **Spend once** (Alpha A12 One Opportunity to Spend; Hotel H15 Enumeration at Every Level)
3. **Answer every 4 months** (Alpha A12's four-month clock; NBBF 05 Review and Reauthorization; NBBF 07 Audit)
4. **Clawback** (India I11 One Clawback, Fully Funded)
5. **See it all** (Golf, the public ledger; NBBF 11 Public Transparency)

A **filled** stage = this team's work moves that stage; **hollow** = not this team's job; a **half** mark = partly. Under the bar, one line: "Team America works on stage 1: tax once. Teams on stages 2–4 complete the loop." Members can see at a glance which stages have no team yet, and a link under a hollow stage opens Find a team filtered to it.

### Honest signals on each row and team page
- **What the work fixes**, in one line, and **what it doesn't** (for example: "H.R. 25 doesn't touch spending, debt or property tax").
- **Control rating of the bill it backs:** counts of strong / partial / silent, with a link to the full rating.
- **Activity:** last team action date and the member dots (work this week), already built.
- **Seats** (1 of 9) and **days left** to the goal.
- **Who's in it:** call signs only, for signed-in members.
- Nothing inflated: no "join the winning team" language; empty stages and silent controls are shown, not hidden.

### Team America (H.R. 25) rated against the AGCL controls (Claude's first read, 2026-12-27)
Sources: the AGCL control files (read today) and H.R. 25 as Claude knows it from earlier Congresses. **The bill text was not re-read today: UNVERIFIED until checked against govinfo.gov.** Ratings: STRONG = H.R. 25 does what the control asks; PARTIAL = some of it; SILENT = the bill doesn't address it.
| Control | Rating | Why |
|---|---|---|
| 000 Scripture Chief | SILENT | A tax statute; it doesn't cite or conflict. |
| 00A Alpha, Authority and Expiration | PARTIAL | The sales tax sunsets if the 16th Amendment isn't repealed within 7 years, but nothing else expires; no four-month answer (A12). |
| 00B Bravo, Signal | SILENT | |
| 00C Charlie, Property Rights | **STRONG** | C14 One Tax, One Bite: one retail tax on new goods and services, collected once at final sale; no tax on income or savings; used goods untaxed. PARTIAL on the rest of C14: federal only, so the state and local shares and property tax (C8) are untouched. |
| 00D Delta, Exit | PARTIAL | Paying when you buy lets a household time and limit its tax (D7), but there's no formal exit path. |
| 00E Echo, Debt | PARTIAL | The prebate is a standing monthly payment from future revenue, so under E13 (A Promise Is a Debt) it must be declared as one; the bill doesn't address the national debt. |
| 00F Foxtrot, Black Swan | SILENT | No declared failure modes (for example a deep drop in spending). |
| 00G Golf, Transparency | **STRONG** | The tax is shown on the receipt. PARTIAL against the full public ledger (G7–G9), which the bill doesn't create. |
| 00H Hotel, Constitutional | **STRONG** | H13 One Class of Taxpayer: one rate, one base, one prebate formula for every household; ends hidden payroll and corporate taxes (H7). |
| 00I India, Enforcement | SILENT | No clawback (I11). |
| 00J Juliett, Version | PARTIAL | Pairs with repealing the 16th Amendment, but doesn't write the tax form into the Constitution (J12). |
| 00K Kilo, 00L Lima, 00M Mike | SILENT | Drafts, not adopted; H.R. 25 doesn't address them. |
**Summary:** 3 strong, 5 partial, 6 silent. This is the **bill's** rating: H.R. 25 covers stage 1 (tax once) only. **The team's** rating is separate (James, 2026-12-27): what its members support plus its record of actions. Team America supports all control documents for now.
**Note on James's wording:** James said the FairTax team supports "one opportunity to spend." From the control text, H.R. 25 matches **Charlie C14, One Tax, One Bite** (one opportunity to **tax**). One Opportunity to Spend is **Alpha A12**, which H.R. 25 doesn't address. James confirmed 2026-12-27: taxes only.

## Rules for all of these
- No names other than call signs; county-level only; the member's own place stays Only Me.
- Shapes and words, never color alone (James is colorblind).
- The GitHub roster stays the source of truth for who is on a team.
- Allies are links, labeled as outside groups; no endorsement.

## Decisions
- **2026-12-27, James (A):** For the first build **every team supports all control documents** (like Team America); bars start fully outlined and fill from each team's record; teams narrow their lists later by pull request. Built in Team Sync 0.30.0 (PR #54).
- **2026-12-27, James (A):** The Runtime bar shows **supports as an outline and record as a fill**: a stage is outlined when the team's members support it, and filled once the team's record shows work on it. A small line under the bar names the bill the team backs and its stages ("Backs H.R. 25: stage 1"). Team America today: all five outlined, stage 1 filled.
- **2026-12-27, James (A + team rule):** **H.R. 25 supports taxes only (Charlie C14, stage 1), not spending.** Team America also **supports the NBBF**. **A team's rating = what its members support + its record of actions**, and it will change over time. **For now Team America is treated as supporting all control documents** (AGCL, NBBF, NBEF).
- **2026-12-27, James (A):** Every team shows the **five-stage Runtime bar** (Tax once · Spend once · Answer every 4 months · Clawback · See it all), each stage filled, half or hollow, on its Find a team row and at the top of its team page.
- **2026-12-27, James (A, changed):** Teams are organized by control documents, and **a team serves more than one control, almost always** (no limit of one plus two). Teams are **listed under the controls they work toward**, searchable by **checking control boxes** as well as by name. Each group gets a **dashboard bar showing how its work fits the whole Runtime system**. A team can back **H.R. 25 and other control documents**, or any bill. Rows must give **honest signals** for deciding to join. (Brainstorm in section 9.)
- **2026-12-27, James (D):** Organize Find a team by the **AGCL, NBBF and NBEF control documents, not the 10 AGCL points** (brainstorm in section 8). The point-based order and the "all 10 points" rule are superseded once section 8 is decided.
- **2026-12-27, James (A):** The inviter's vouch is **not** approval: a team admin still clicks Approve, even when the inviter is that team's admin. The "Invited by" tag shows who brought them.
- **2026-12-27, James (A):** An invited recruit may **ask to join all of the inviter's teams with one click**; each request is tagged "Invited by <inviter's call sign>". Everyone else keeps one request at a time.
- **2026-12-27, James (A):** At the national level **all 10 AGCL points always show**; a point with no open team says "No team yet: start one."
- **2026-12-27, James (outside groups):** An outside group qualifies only if it **agrees with at least one AGCL control document**. A group that wants to reform H-1B (rather than end work-visa programs) **probably would not qualify** (James: "I think"). **A communist group would never be part of this system.** Outside groups don't hold up the build today: Find a team ships without the Allies line, and allies are added later.
- **2026-12-27, James (A + order):** "Find a team" is a **tab on the member's profile**, opened by Next step. Order: **national FairTax team first, other national teams by AGCL point, then state teams in the same order, local teams at the bottom. Full teams are not shown.** Brainstorm outside groups, H-1B groups, and preloaded teams for invited recruits before building.

## Open questions
1. (Decided: all 10 points always show, A.)
2. (Decided: allies must agree with at least one control document; added after the first build. Meaning to confirm later: how an ally's agreement is checked, and who approves.)
3. (Decided: yes, one click, tagged with the inviter; others keep one at a time.)
4. (Decided: no; a team admin still approves.)
5. (Superseded 2026-12-27: James chose control documents instead of AGCL points; see section 8.) Which AGCL point does each current team serve? Claude's suggested map (James to confirm):
   - Team America (national): 01 FairTax
   - Team Kansas (state, property tax elimination): 02 Revenue Sharing (all in or all out: every property tax ends)
   - Kansas Tax Watch (state, tax bills): 02 Revenue Sharing
   - Kansas Budget and Money Watch (state, budget, banking, insurance): 05 R72, Clawback and Enumerated Credit
   - Kansas Commerce and Local Watch (state, commerce and local government): 05 (tax breaks are spending)
   - Kansas Federal and State Watch (state, federal-state affairs, elections): 11+ (no single point)
   - Team Sedgwick County (county, who taxes your lot): 02 Revenue Sharing
6. (Decided: many controls per team, listed under each, check-box search; section 9.)
7. (Decided: all teams support all control documents for now; narrowed later by pull request.)
8. (Decided: yes, five stages, A.)
9. (Decided: H.R. 25 = taxes only, C14; Team America supports all control documents for now.)
10. (Decided: outline = supports, fill = record; bill line under the bar.)
