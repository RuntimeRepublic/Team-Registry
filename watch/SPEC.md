# Watch duties (watch-duty/1, watch-report/1)

**Status:** version 1, 2026-12-30 (James, claude/Watch-Duties-HR25-Brainstorm.md). For entertainment and educational purposes only. Not legal, tax or financial advice.

A **watch duty** is one thing a team watches, kept by one human with their own AI: a bill, a committee, a delegation, a chamber, a department, an agency, a state legislature, or a team job (the newsletter editor). Every duty, whatever its scope, uses the same file. Every weekly run writes the same report file, so reports can be stacked into the newsletter and counted on the map.

## Where files live
- In **each team's own repo**: `watch/duties/<name>.json` (one per duty) and `watch/reports/<week>-<duty id>.json` (one per duty per week).
- This folder (Team-Registry `watch/`) holds the standard: this spec, the checker (`check.js`), examples and tests. Team repos run the same checker on their pull requests.

## Rules
1. **One duty per active member** (team work on GitHub in the last 4 weeks). A duty with no member is `"status": "open"` with `"human": null`.
2. **A team chooses what it watches by vote:** more than half of its active members vote Yes within 7 days, with at least 2 votes. The vote link goes in `voted`. Founding watches set on 2026-12-30 are confirmed by each team's first vote by 2027-01-13, or they come off.
3. **A backup is suggested, not required.** If the human misses 2 weeks, the backup takes over.
4. **Official sources only.** Anything not confirmed on an official page is `"unverified": true`.
5. **The human answers for every report;** the AI reads. A **second member** sets `checked_by` before a report goes into the newsletter.
6. **Call signs only, no personal data.** The checker refuses emails, phone numbers and street addresses.

## watch-duty/1

| Field | Rule |
|---|---|
| `format` | `"watch-duty/1"` |
| `id` | lower case with dashes, unique, for example `team-america-hr25-bill` |
| `team` | team slug |
| `goal` | the team goal this serves, 160 characters at most |
| `scope` | `bill`, `committee`, `member`, `chamber`, `department`, `agency`, `legislature`, `team` or `office` |
| `target` | depends on scope (below) |
| `watches` | what it counts toward on the map: `US-house`, `US-senate`, `US-congress`, `US-executive` (all 15 departments), `US-dept-<name>`, `XX-legislature`, a local body (`KS-county-sedgwick`, `KS-city-wichita`, `KS-usd-266`, `CA-school-riverside-unified`), or `null` for a team duty |
| `status` | `open`, `active` or `paused` |
| `human` / `backup` | call signs (`human` is `null` while open; `backup` may be `null`) |
| `ai` | `{ "type": claude, chatgpt, grok, gemini, copilot or other, "mode": scheduled or manual }` (both `null` while open) |
| `cadence` | `daily` or `weekly` |
| `sources` | official https links |
| `report_to` | folder in the team repo, for example `watch/reports/` |
| `newsletter` | where it lands in "The Watch": `lead`, `on-board`, `committee`, `washington`, `action` or `none` |
| `voted` | `{ "issue": link, "passed": "YYYY-MM-DD" }`, or `null` until the team votes |

**Target by scope**

| scope | required | optional |
|---|---|---|
| bill | `congress`, `bill` | `follow_refile`, `companion` |
| committee | `chamber`, `committee` | `subcommittees` |
| member | `chamber` | `state`, `district`, `members` |
| chamber | `chamber` | |
| department | `department` | `offices` |
| agency | `agency` | |
| legislature | `state`, `chamber` | `committee` |
| team | `team` | `job` |
| office | `office` (the Office Holder page ID: `ks-04`, `ks-sen-c2`, `us-president`, `ks-governor`) | |

## Office watch and coverage (added 2026-12-31)
An **office watch** (`"scope": "office"`) is one member's robot checking one office every day: their own House member, both U.S. Senators and the White House, from the offices in their private My Districts. Anyone can be a watcher; the kit is in `watch/kit/`.

- **Active watcher:** a report filed for this office in the last 7 days.
- **Covered:** a member of Congress at **5** active watchers, the White House at **10** (James, 2026-12-31). Other offices use the `coverage` numbers in their session or term group in `sessions/` (suggestions until a team votes).
- **Covered means we stop recruiting** for that office. If watchers go quiet and the count drops, it starts recruiting again by itself.
- The Office Holder page (`/office/<id>/`) shows the count in words: "3 of 5 watchers, recruiting" or "5 of 5, covered".
- A robot never merges, never publishes and holds no passwords or keys. A second member checks each report.

## watch-report/1

| Field | Rule |
|---|---|
| `format` | `"watch-report/1"` |
| `duty` | the duty `id` |
| `week` | the Monday of the week, `YYYY-MM-DD` |
| `by` | `"CallSign (AI: Name)"` |
| `items` | list of `{ date, what (240 characters at most), source (https), signal, unverified }`; empty if nothing changed |
| `summary` | one line for the newsletter, 200 characters at most |
| `checked_by` | the second member's call sign, or `null` |

**Signals:** `progress` (moved toward the goal), `setback` (moved away), `watch` (no change, keep looking), `action` (members should do something now). Shown in words and shapes, never color alone.

## By AI type
The duty file and the prompt are the same for every AI (`prompts/watch-duty.md`). Only `ai` says how it runs:
- `claude` + `scheduled`: a scheduled task runs the prompt and can open the report pull request itself (GitHub connected).
- `chatgpt` + `scheduled`: a scheduled task writes the report JSON; the human pastes it into the pull request.
- `grok`, `gemini`, `copilot`, `other` + `manual`: the human runs the prompt weekly and pastes the JSON.
Feature details for each AI's scheduling and connectors are UNVERIFIED until checked on each vendor's help pages.

## The Watch (newsletter)
Every Saturday, with the weekly close, the week's **checked** reports are gathered into one section per team: lead item, On board changes, committee lines, Washington this week, and one action item. James approves it, and it runs in Monday's Exit Point issue. Nothing is sent automatically.

## Checking
`node watch/check.js <file or folder>` checks the form, links, call signs and personal data. It does not check facts.
