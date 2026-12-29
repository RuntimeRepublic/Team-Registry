# Post Formats and Table of Contents Brainstorm

**Status:** Brainstorm, started 2026-12-27. Decided: tool pages one column; TOC rule (800+ words, 4+ headings); one format per post plus short topic list.
**What it is:** which BlueprintLiberty.com pages get a Table of Contents (TOC) and a side column, and whether the post categories should be reworked into a small set of formats.

## James's asks (2026-12-27)
- Pages like **How to Train Your AI** should be treated like the member profile: one column, no TOC or newsletter column.
- **Only certain types of posts need a TOC. Nothing else.**
- Look at the posts and rethink the formats.

## What's on the site (checked live 2026-12-27 through the public WordPress API)
- 134 posts and 11 pages.
- **Categories do two jobs at once:** topic (Kansas, Taxation, Point 01–10) and display (Template — Blueprint TreeView 52, Template — Default Post 25, Post Type 1, Uncategorized 18). Many posts carry 5 to 15 categories.
- **"Essay" is on 93 posts**, from 150-word social replies to 2,400-word long reads, so it doesn't tell the site how to show a post.
- **Short posts with no headings:** Social Comments (MEME, 11) and Social Post Reply (7) run about 220–350 words with 0–1 headings; many recent Runtime Republic Training essays run about 500–900 words with 0 headings. A TOC there is empty or has one line (as on NewGuy's profile: "1.2.1.").
- **Long structured posts:** White Papers, Bill Drafts, AGCL Points, Control Documents and long essays (for example The Kansas Plan, 2,419 words, 46 headings; Point 09, 30 headings; Whose Money, Whose Limits, 2,463 words).
- **Tool pages:** How to Train Your AI (7,799 words, 23 headings: an interactive calculator) and Team Registry (map). These are tools, not reading.

## Ideas (Claude's suggestions, not decided)
1. **One column with no TOC on tool pages** (How to Train Your AI, Team Registry, Welcome, First Job), same as member pages. A tool page can keep its own section jump menu inside the page.
2. **TOC rule, options:**
   - (a) Automatic: a TOC only when a post has at least 800 words **and** at least 4 section headings. Works on old posts with no retagging.
   - (b) By format: only White Paper, Bill Draft, AGCL Point, Control Document and Training long reads.
   - (c) Both.
3. **Formats instead of display categories:** each post gets exactly one format, kept apart from topic categories:
   | Format | Example | TOC | Side column |
   |---|---|---|---|
   | Essay | Who Owns Your Tax Dollar? | only if long (rule a) | newsletter for signed-out visitors |
   | Long read / White paper | The Kansas Plan | yes | TOC |
   | Bill draft | Bill 1 State Participation | yes | TOC |
   | AGCL point / Control document | Point 09 | yes | TOC |
   | Social reply (short) | MEME posts | no | none, one column |
   | Tool page | How to Train Your AI | no | none, one column |
   - "Template — Blueprint TreeView", "Template — Default Post", "Post Type" and "Uncategorized" retire once Elementor's display conditions use the format instead.
4. **Topic categories trimmed** to a short list (AGCL points 1–10, Kansas, Federal, Property, Money, Government) so readers can browse by subject.

## Found while looking
- **Two debt clocks disagree.** How to Train Your AI shows $40,861,387,… at about $84,795 a second (average since 2026-07-31); the profile clock shows $40,865,10… at about $98,480 a second (Treasury's last 60 daily figures). Both start from the same Treasury figure of $40,833,934,536,083 for 2026-12-23. They should use one rate rule.

## Found before applying (2026-12-27, after James's review)
- **Backup:** fresh All-in-One WP Migration backup made 2026-12-27 10:15 (2.22 GB).
- **The site already has a format parent:** "Post Type" (id 29) with children Essay (30), White Paper (31), Bill Draft (32), Social Post Reply (33), AGCL Points (34), Direct Message, Political Strategy, U.S. Constitutional Drafts, X Post, TruthSocial Post; Social Comments (MEME) and Exit Point Toons sit under Essay. "Topics" (id 35) is the topic parent.
- **The Template categories drive Elementor:** Theme Builder's "Elementor Single Post Default" applies to posts in category #85 (Stay Informed; see correction below) and "Blueprint Post – TreeView" to category #27 (Template — Blueprint TreeView). The Header also has a posts-in-category condition. "Page — Default" applies to all singular pages (that is the template with the TOC column). Removing a Template category before the templates' conditions change would switch those posts to another layout.
- **Claude's suggested order (not decided):** (1) use Post Type as the format parent, renamed "Format", with five children: Essay, Long Read (renamed from White Paper), Bill Draft, AGCL Point (renamed from AGCL Points), Social Reply (renamed from Social Post Reply); fold the smaller ones into those; give each post exactly one. Renames keep each category's web address. (2) Switch the Elementor templates' conditions from the Template categories to formats. (3) Then retire the Template categories and Uncategorized.

## Step 1 done (2026-12-27 ~10:25)
- Renamed (web addresses unchanged): Post Type → **Format** (/post-type), White Paper → **Long Read** (/white-paper), AGCL Points → **AGCL Point** (/agcl-points), Social Post Reply → **Social Reply** (/social-post-reply), Property Rights & Ownership → **Property**.
- New topics under Topics: **Federal** (169), **Money** (170), **Government** (171).
- All 134 posts updated through the WordPress API: each has exactly one format (Essay 59, Long Read 16, Bill Draft 9, AGCL Point 22, Social Reply 28) and the new topics per the review sheet. Direct Message, Political Strategy, U.S. Constitutional Drafts, X Post, TruthSocial Post, Social Comments (MEME) and Exit Point Toons are now empty (not deleted).
- Template categories untouched, so layouts are unchanged. Checked: Point 09 still uses the TreeView template (75), a Stay Informed post the Default Post template (77), and 19 Votes the Page — Default template (28).
- Correction: category #85 is **Stay Informed**, not "Template — Default Post". The Default Post layout applies to posts in Stay Informed (28 posts).
- Not done yet: the Old topic categories (Governance, Taxation, Honest Money, etc.) are still on posts; Faith topic undecided.

## Review sheet
- **Post formats review** (Claude Sheet, private): https://claude.ai/artifact/Qg6fEiYPugPJXnEkoRb55c . One row per post: title, suggested format (dropdown), topics, TOC yes/no, words, headings, why, date, post ID; plus two tool pages. Sorting rules: social categories → Social reply; Bill Draft or Constitutional Drafts → Bill draft; AGCL Points, Control Documents or a "Point N" title → AGCL point; White Paper or 1,500+ words → Long read; under 400 words with 0–1 headings → Social reply; else Essay. "Faith (new?)" marks posts tagged Culture Church or King of Kings, a topic not on the short list. "(none)" means no topic matched.

## Decisions
- **2026-12-27, James (A):** **One layout for all posts**: the Page — Default look (picture and content left, side column right), with the TOC built from the main column only, shown only when the TOC rule says yes; posts with no TOC become one clean column. TreeView and Default Post retire (step 2), then the Template categories (step 3). Also PR #49 (Team Sync 0.27.0): tool pages one column; TOC rule in code.
- **2026-12-27, James (A):** Apply formats by reusing Post Type as Format, in three steps (formats; Elementor conditions; then retire Template categories and Uncategorized).
- **2026-12-27, James (A):** Claude drafts the format list for James to review before anything changes on the site; applied after a backup.
- **2026-12-27, James (A):** Rework categories: **one format per post** (Essay, Long read, Bill draft, AGCL point, Social reply, Tool page; the format sets the design) plus a **short topic list** (AGCL points 1–10, Kansas, Federal, Property, Money, Government). The Template, Post Type and Uncategorized categories retire.
- **2026-12-27, James (A):** A TOC shows **automatically, only on posts with at least 800 words and at least 4 section headings**. Everything else has no TOC.
- **2026-12-27, James:** Tool pages like How to Train Your AI get one column like the member profile. Only certain post types get a TOC.

## Open questions
1. (Decided: automatic, 800+ words and 4+ headings.)
2. (Decided: one format per post plus a short topic list.)
5. (Decided: Claude drafts, James reviews, then apply after a backup.)
6. Add a Faith topic (Culture Church, King of Kings) to the short list?
3. Debt clock rate: which window (since July 31, or the last 60 daily figures)?
4. Which pages count as tool pages?
