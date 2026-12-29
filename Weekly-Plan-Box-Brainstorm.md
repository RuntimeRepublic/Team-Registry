# Weekly Plan Box Brainstorm

**Status:** Built 2026-12-27: Team Sync 0.32.0 (PR #63) and 0.32.1 (PR #64, navy tabs, This week first). James's three weeks of letters are loaded. 0.33.0 (PR #65) adds the Do this now panel; the Watch how video comes next.
**James's ask:** a planning box on the website called **"5 or more items you plan this week to defend liberty and increase your spending power."** As members use their AI and make decisions, those decisions show up in the box. James wants to make decisions here (with Claude) **just like a user would** and see them appear on the website. The box has **tabs for past weeks** and, at the bottom, a **list of letters answered**. Users **photograph letters, front and back, and log them on the website.**
**Related:** claude/Letters-This-Week-Plan.md (this week's letters are James's first items), claude/Letter-Workflow-Brainstorm.md, claude/Member-Dashboard-Brainstorm.md (profile as the first dashboard; Needs-you card), PFM week rule (weeks Sunday to Saturday, folders yyyy-ww-mm-dd).

## How it could work (Claude's suggestions, not decided)
### The box (on the member's profile, under the icon bar)
- Title: **"5 or more items you plan this week to defend liberty and increase your spending power."**
- One row per item: a mark (hollow = planned, gold check = done, X = dropped, never color alone), the item in one line, its kind (Letter · Team task · Learn · Spending power · Other), and a link (the letter card, the team, the bill).
- A counter: "3 of 6 done" and a hint when fewer than 5 are planned: "Plan at least 5."
- **Tabs across the top: This week · Last week · earlier weeks** (by week, Sunday to Saturday, labeled like "Dec 27 – Jan 2").
- **Letters answered** list at the bottom: office, issue, date sent, date answered, days it took, with a link to the reply photos.

### How AI decisions get into the box
- **The member's AI writes the week's plan as a small file** in a fixed format (items, kind, status, link), and the site shows it. Same pattern as everything else on the site: the AI does the work, the site displays it.
- When James decides something with Claude (like this week's 5 federal letters), Claude writes the item into his plan file, and it shows up on his profile within the hour, exactly as it would for any member using their own AI.
- Marking an item done is the same: the AI (or the member, by editing the file) flips it to done.
- **A copy box on the profile** gives the prompt: "Read my plan file and the plan rules; help me plan 5 or more items this week; update the file."

### Where the plan file lives (the main open question)
1. **Public, in Team-Registry** (plans/<login>/<week>.md): simple, the site already reads Team-Registry; but everyone can see each member's plan.
2. **In the member's own private repo:** private; but the site can't read a private repo without a GitHub token per member (a bigger build).
3. **On the website** (the member pastes or types items into the box; their AI drafts them): private to the member; breaks the "site is read-only" rule, but this is the member's own page.

### Logging letters with photos
- **"Log a letter" button:** front photo and back photo, office, issue, sent date or answered date.
- **Two kinds:** letters *sent* (the open letter, already planned to post on GitHub with photos, address cropped) and letters *answered* (the reply from the office).
- **Where the photos go:** today's open-letter plan puts photos on GitHub; James's rule elsewhere is "never commit media to GitHub." Options: keep letter photos on GitHub (open record, address cropped), or store them on the website, private to the member, with only the facts (office, dates) public.
- Replies may contain the member's address and the office's letterhead; the site should warn and offer a crop step before upload.

## Where letter photos can live (James, 2026-12-27: "I do not have a way to store media… maybe we could post on Discord"; Claude's notes, not decided)
| Option | Good | Weak |
|---|---|---|
| **Discord** (a private channel per team, photos posted there) | free; members already use it; phones post photos easily | attachment links expire (Discord signs them and they stop working after a while), so the website can't show them later; Discord isn't a record (James's own rule: "Discord is not a repo"); anyone in the channel sees the address on a reply |
| **The website itself (SiteGround)**, a private folder | already paid for; the plugin can shrink each photo (about 200 KB) and serve it only to the member and admins; the public sees only the facts | uses hosting space (22 letters a week × 2 photos × 200 KB ≈ 9 MB a week, about 0.5 GB a year); must be kept out of the public uploads folder and out of backups people download |
| **Google Drive** (James's or each member's) | free space; private by default | each member links their own Drive; the site can't check the photo exists |
| **Cheap object storage** (for example Backblaze B2 or Cloudflare R2) | built for files; pennies a month; private links | a new account, keys and a monthly bill |
| **No photo stored**: the member keeps the photos on their phone; the site records only the facts plus a fingerprint of each photo | nothing to store; nothing private can leak | nobody else can see the reply; proof depends on the member keeping the photo |
- **Suggested:** the website's private folder for now (small, shrunk photos; member and admins only; facts public), with a fingerprint of each photo recorded so the open record can prove it later. Discord stays for talking about letters, not for keeping them.

## Click an item: breadcrumb, starter prompt and video (James, 2026-12-27; decided A, built in 0.33.0 except Watch how and Mark done)
- **James's ask:** leave a breadcrumb and a video showing how to do an action with your AI; maybe clicking a letter gives a starter prompt.
- **Click any item in the plan box** and it opens a small "Do this now" panel under it:
  - **Breadcrumb** at the top: My plan › This week › Letter › President Trump (LTR-0006), so the member always knows where they are and can step back.
  - **Starter prompt, already filled in** for that item: the office, the issue card, the deadline, the control documents and the letter rules, with a Copy button. For a letter it's the same prompt as step 2 of "working one letter".
  - **The steps for that kind of item** as a short checklist (for a letter: get the address · write with your AI · check it · note your work · print, sign, photograph · mail · log it · tick it off).
  - **"Watch how" link** to the help video for that kind (a letter video joins the six onboarding videos).
  - **Buttons:** Log this letter (opens Log a letter with the office and issue already filled) · Mark done.
- The plan list format gains optional fields so the AI can fill them: office, card, deadline (for example `- [ ] Letter: President Trump | card=LTR-0006 | due=2027-01-31`).

## After the first real letter (James, 2026-12-27; Claude's suggestions, not decided)
- **Bug found and fixed:** plans saved before 0.33.0 had no office field, so the prompt said "my elected official" and Grok wrote LTR-0006 to Rep. Estes asking him to urge the President. Fixed in 0.33.1 (no office -> the AI must ask) and 0.33.2 (office read from saved text).
- **Footer links:** opened LTR-0006 as Team-America issue #52 (James's yes, A) and PR #53 adds letters/offices/ with the White House page. No office pages existed before, including KS-4's.
- **James's ask:** where is the Dashboard on the back with the standard slider bars? It lives only in the letter-maker draft (WordPress page 2682, Estes and H.R. 25); the Do this now panel doesn't use it yet.
- **James's ask:** a safety check like Claude's review, but run by the member's own AI (Grok). Suggested: a second copy box in the panel, "Check before you print": office addressed directly, one issue, no [n] or blanks, every footer link opens, address from the official site with date, no home address in the open copy, fits one page; answer PASS or a numbered fix list.
- Suggested order: (1) check prompt + card link in the prompt (0.33.3); (2) "Make my letter PDF" in the panel with the back-page bars; letters with no scored bill (like LTR-0006) need "if they act" scores first.

## Rules for all of these
- Call signs only; no home address, phone or account numbers in anything public.
- Shapes and words, never color alone.
- Weeks run Sunday to Saturday, Central time.

## Open questions
1. (Decided: on the website, private to the member.)
2. (Decided with the plan: the member sees it; teammates see counts only.)
3. (Decided, changed: photos stay on the member's computer; only fingerprints and facts are saved.)
4. (Decided: any liberty or spending-power step, tagged by kind.)
5. (Decided: build the Do this now panel; Watch how link after the video is recorded.)
6. Check-before-print prompt, card link, and back-page bars in the panel: which first?

## Decisions
- **2026-12-27, James (A):** Build the click-an-item **Do this now** panel now: breadcrumb, filled-in starter prompt with Copy, steps checklist, the item's link, Log this letter (prefilled). The Watch how link is added once the letter help video is recorded. Built as Team Sync 0.33.0 (PR #65).
- **2026-12-27, James (A):** Any step that **defends liberty or builds spending power** counts toward the 5 or more: a letter, a team task, a lesson, a county map, or a personal-finance step (for example "track every receipt this week"). Each item is tagged with its kind; the box shows the mix.
- **2026-12-27, James (changed, simpler):** **No photos stored on the website.** When a member logs a letter, their browser computes a fingerprint (SHA-256 hash) of the front and back photos **on their own computer**; only the fingerprints and the facts (office, issue, dates) are saved. The member keeps the photos on their own computer or phone. Anyone the member later shows a photo to can check it against the fingerprint. Replaces the private-folder decision below (nothing to store, nothing private can leak; the storage snag goes away).
- **2026-12-27, James (A):** Letter photos (front and back) go in **the website's private folder**: shrunk to about 200 KB, visible only to the member and admins; the public sees only the facts (office, issue, dates); a fingerprint of each photo goes in the open record. Discord is for talking about letters, not keeping them.
- **2026-12-27, James (A):** The weekly plan lives **on the website, private to the member** (the member's AI drafts items; the member pastes or ticks them; teammates see counts only). **Snag:** there's no place to store media yet; brainstorm where letter photos go (Discord suggested).
