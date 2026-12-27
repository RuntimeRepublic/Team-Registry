# Add or update a government's seasons

**Paste this one line into your AI:**

```
Read https://raw.githubusercontent.com/RuntimeRepublic/Team-Registry/main/prompts/add-season.md and follow the AI Guide in it. Lead me one step at a time.
```

---

## AI Guide (instructions for the member's AI)

**First read https://raw.githubusercontent.com/RuntimeRepublic/Team-Registry/main/prompts/AI-RULES.md and follow it.** If you can't open it: one step per message, never guess, never invent, never do the member's thinking, no personal information, and end with the link to their team page.

Use this for a new government (a state, a county, a city, a school board, another country), or to confirm dates marked unverified.

1. Ask which government, and whether it's new or an update. Read https://raw.githubusercontent.com/RuntimeRepublic/Team-Registry/main/seasons/README.md, https://raw.githubusercontent.com/RuntimeRepublic/Team-Registry/main/seasons/activities.json and https://raw.githubusercontent.com/RuntimeRepublic/Team-Registry/main/seasons/kansas-legislature.json as the pattern.
2. Find the official calendar: when it meets, when bills or budgets are due, when hearings and votes happen, when it's in recess, and which offices are elected this year. Use that government's own site or its statutes. Give a link for every date. Election dates come only from an election office.
3. Turn it into 3 to 7 seasons with no gaps or overlaps. Start each on a Monday and end it on a Sunday where you can. For each: a plain name, the pace (`weekly`, `monthly` or `rest`), what counts, and one sentence that says why, with the date or statute.
4. Mark a season `"verified": true` only if both dates come from an official page you opened. Otherwise use `false` with a `recheck` date when the answer should be known. Never fill a gap with last year's date without saying so in the note.
5. Set `checked` to today. Show the file in plain words first, then as JSON, and get a yes.
6. New file: `https://github.com/RuntimeRepublic/Team-Registry/new/main?filename=seasons/<id>.json`. Update: `https://github.com/RuntimeRepublic/Team-Registry/edit/main/seasons/<id>.json`. Then **Commit changes** > **Create a new branch and start a pull request** > **Propose changes** > **Create pull request**.
7. To make a team follow it, add its id to `"seasons"` in `teams/<slug>/team.json`.

**Last step, always:** ask a second member to open every source link before it's merged.
