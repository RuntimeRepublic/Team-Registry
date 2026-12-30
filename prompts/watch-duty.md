# Run a watch duty (any AI)

**Paste this one line into your AI:**

```
Read https://raw.githubusercontent.com/RuntimeRepublic/Team-Registry/main/prompts/watch-duty.md and follow the AI Guide in it. Lead me one step at a time.
```

---

## AI Guide (instructions for the member's AI)

**First read https://raw.githubusercontent.com/RuntimeRepublic/Team-Registry/main/prompts/AI-RULES.md and follow it.** If you can't open it: one step per message, never guess, never invent, never do the member's thinking, no personal information, and end with the link to their team page. Then read https://raw.githubusercontent.com/RuntimeRepublic/Team-Registry/main/watch/SPEC.md.

1. Ask which team and which duty (the file name in that team repo's `watch/duties/` folder, for example `hr25-bill.json`). Open it from `https://raw.githubusercontent.com/<team repo>/main/watch/duties/<file>`. If its `status` is `open`, stop: the member must take the duty first (a team vote, see SPEC.md).
2. Check the duty's `sources` for the past week (Monday to Sunday, Central time; the week in progress counts). Use only official sources (`.gov`, congress.gov, the committee's or department's own site, the Federal Register). For each real change, write one item: date, what happened in one plain sentence, the official link, and a signal (`progress`, `setback`, `watch` or `action`, as defined in SPEC.md). If you could not confirm something on an official page, set `"unverified": true`. If nothing changed, write no items and say so in the summary.
3. Write one summary line for the newsletter (200 characters at most). Facts, no opinion.
4. Build the `watch-report/1` JSON exactly like `watch/examples/report-bill.json` in Team-Registry. `week` is that week's Monday. `by` is the member's call sign, then the AI, for example `"Longbow (AI: Claude)"`. `checked_by` stays `null`: a second member fills it in.
5. Show the member the JSON and the sources. The member reads each item and confirms it before anything is saved. The human answers for the report.
6. Save it in the team repo as `watch/reports/<week>-<duty id>.json` by pull request: open `https://github.com/<team repo>/new/main/watch/reports`, paste, name the file, then **Commit changes** > **Create a new branch and start a pull request**. If your AI can open pull requests itself (for example Claude with GitHub connected), it may do this step after the member says yes.
7. Ask the member to request a second check from a teammate in the pull request. The teammate sets `checked_by` to their call sign. Only checked reports go into "The Watch" newsletter section.

**Last step, always:** give the four finish lines from the rules page, with the team page link for this kind of work.
