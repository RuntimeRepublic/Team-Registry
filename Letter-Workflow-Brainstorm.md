# Letter Workflow Brainstorm: start on the website, show your work, listed in the group

**Status:** Brainstorm, started 2026-12-27 (James). Nothing below is decided unless it's under Decisions.
**James's ask:** "If I write a letter to my congressmen, how is the workflow going to go? I want people to show their work and start on the website, then have it listed in the group."
**Builds on (already decided):** claude/Open-Letters-Plan.md (Nov 28: LTR cards, one issue per letter, open letters with letter and envelope photos, offices pages, letters log); claude/Team-America-Open-Letters-Work-Order.md (Team-America/letters/ folder, AI-RULES.md, log.csv; built, no LTR cards opened yet); claude/Letter-Back-Dashboard-Brainstorm.md (staff "Dashboard at a Glance" back page); claude/Member-Dashboard-Brainstorm.md 4b (My Officials tab opens a full-width Write work surface; Rep. Estes only first, admins only while a draft).
**Standing rules:** one issue per letter; sent as an individual; the member's own AI writes it, never another member's wording; any AI prompt names the repos; open letters never show home address, phone or account numbers; call signs only on the site.

## The workflow (Claude's draft, not decided)
1. **Start on the website.** Me → **My Officials** (or the **Write** button on an LTR card shown on the team page). The member sees their own officials (from My Districts, Only Me) and the open issue cards (LTR-0001 …). They pick one office and one card, or propose a new issue (opens a new LTR card on GitHub).
2. **Draft with your own AI.** A copy box with the prompt: read the card, the AGCL controls it rests on, Team-America/letters/AI-RULES.md and the office's official page; write a fresh one-issue letter in my words. The member pastes the draft back into the work surface.
3. **Show your work** (new step). Under the draft, a short "Work" box the member fills (their AI can fill it too):
   - **Sources:** the official links the letter rests on (the site checks there's at least one .gov or official link).
   - **Controls:** which AGCL / NBBF controls the ask rests on (check boxes, same list as Find a team).
   - **What I checked:** one or two lines ("Confirmed the bill number and status on congress.gov on Dec 27").
   - **AI used:** Claude, ChatGPT, Grok… (no conversation posted).
   - This goes into the open record with the letter, so staff and teammates can see the letter rests on sources, not opinion.
4. **Preview and print.** Front (letter with the standard footer and QR) and back (Dashboard at a Glance), built in the browser; Save as PDF; print, sign, mail. Name and return address are typed in the browser only, never sent to the site.
5. **Post it to the group (open letter).** The site hands the member filled-in GitHub links, like Ask to join's steps table:
   | Step | Open | What to do |
   |---|---|---|
   | 1 | letter.md | the text as mailed, with the footer; call sign at the bottom, no home address |
   | 2 | work.md | the Work box: sources, controls, what I checked, AI used |
   | 3 | meta.yml | card, office, state, district, date sent |
   | 4 | Upload photos | signed letter and sealed envelope, return address cropped |
   One pull request per letter in Team-America/letters/LTR-xxxx/<login>/<office>/.
6. **Second check (optional).** A teammate reviews the pull request (sources open, one issue, no personal details) before it merges; this counts as their team work for the week (member dots).
7. **Listed in the group.** On merge, the letters log rebuilds; the registry feed carries counts and rows (call sign, card, office, sent, days waiting, reply) and the team page gets a **Letters** tab: who wrote to whom on which issue, days waiting, replies. The office page (all letters to Rep. Estes) updates too.
8. **Reply.** When a reply comes, the member adds reply.md / reply.jpg the same way; the row flips to "Reply received" and the days-waiting clock stops.
9. **Credit.** Each mailed letter is team work for that week (member dot); the Needs-you card shows "1 letter to check" to teammates while a pull request waits.

## Build plan, stage 1 (Claude's draft, not yet started)
1. **Team-America (GitHub):** open the first issue card (LTR-0001, an issue James picks), add work.md and the fingerprint fields to the letters folder rules, the letters log action lists "Open Letter" rows, and the office page for Rep. Estes.
2. **Team-Registry feed:** carry each team's letter rows (call sign, card, office, sent, days waiting, reply) to the site.
3. **Plugin:** My Officials tab (admins only in stage 1; Rep. Estes); the Write page (pick card → AI copy box → paste draft → show-your-work box → preview front and back → print/PDF → address removed, fingerprints computed in the browser → steps table of filled-in GitHub links); the Letters tab on the team page and the "Open Letter" label.
4. **Test:** James writes, prints, mails and posts one real letter; a teammate (or Claude) checks; it appears on Team America's Letters tab and Rep. Estes's office page.

## Fingerprint note (Claude, 2026-12-27, not decided)
- A plain fingerprint of the "before" letter could let someone test guesses: they know the posted text and the member's district, so they could try street addresses until one matches. Fix: the browser adds a **random secret (a salt)** to the "before" fingerprint and prints it in small type on the PDF's last page (or keeps it with the member's copy). Without the salt nobody can test guesses; with the member's PDF, anyone can check it.

## Where it fits the site's read-only rule
The site never stores the letter: drafting and preview happen in the member's browser; the record lives on GitHub via the filled-in links; the site only shows what GitHub publishes (the registry feed). Same pattern as Ask to join.

## Open questions
1. (Decided: sources, controls, what I checked, AI used.)
2. (Decided: optional.)
3. (Decided: browser only; removed after printing; before/after fingerprints.)
4. (Decided: the card's team plus the office page.)
5. (Decided: three stages.)

## Decisions
- **2026-12-27, James (A):** The first issue card is **LTR-0001 Audit the Social Security liability** (from Team-America/letters/CARDS-TO-OPEN.md).
- **2026-12-27, James (A):** Roll out in **three stages**: (1) **Rep. Estes only, admins only**: James writes one real letter end to end; (2) add **James's two U.S. Senators**; (3) open to **members, starting with Team America**.
- **2026-12-27, James (A):** Each Open Letter is listed on **the team the issue card belongs to** (Team America for federal letters, Team Kansas for state letters) **and on the office's own page** (every letter to that office).
- **2026-12-27, James (A + removal + fingerprints):** Name and return address are **saved in the member's own browser only** (filled in on each letter, "Forget my address" button, never sent to the site). **After printing, the posted open-letter copy has the address block removed automatically.** The browser records two **digital fingerprints (SHA-256 hashes)** in meta.yml: one of the full letter as printed (**before** removal) and one of the posted copy (**after**). Anyone holding the member's PDF can prove the posted letter matches what was mailed, minus the address, without the address ever being public.
- **2026-12-27, James (A + label):** "Show your work" = **sources, controls, what I checked and which AI**, posted with the letter (work.md); a teammate's double-check is **optional**. Every letter is always listed as an **"Open Letter"** (label on the team's Letters tab, the office page, and the letter's own title).
