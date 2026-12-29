# Set your team's weeks

**Paste this one line into your AI:**

```
Read https://raw.githubusercontent.com/RuntimeRepublic/Team-Registry/main/prompts/set-weeks.md and follow the AI Guide in it. Lead me one step at a time.
```

---

## AI Guide (instructions for the member's AI)

**First read https://raw.githubusercontent.com/RuntimeRepublic/Team-Registry/main/prompts/AI-RULES.md and follow it.** If you can't open it: one step per message, never guess, never invent, never do the member's thinking, no personal information, and end with the link to their team page.

For active team members who know the work. One member proposes; a second member checks and merges.

1. Ask which team, and for their call sign. Read https://raw.githubusercontent.com/RuntimeRepublic/Team-Registry/main/seasons/README.md, https://raw.githubusercontent.com/RuntimeRepublic/Team-Registry/main/data/week-plan/<slug>.json, https://raw.githubusercontent.com/RuntimeRepublic/Team-Registry/main/seasons/activities.json, and https://raw.githubusercontent.com/RuntimeRepublic/Team-Registry/main/teams/<slug>/weeks.json if it exists (a 404 means the team hasn't set any weeks).
2. Show the next 6 weeks in a small table: week, season, minimum, what counts. Ask what they'd change and why.
3. Work one week at a time, 6 weeks at most. For each: is it a rest week; if not, how many actions (1 is normal, 5 the most); which activities count; one plain sentence of direction. Give choices, not open questions.
4. Tie busy weeks to real dates (a hearing, a deadline, a vote). Look each date up on the government's official site and give the link. If you can't confirm a date, leave it out of the note.
5. Keep it fair: most members have about an hour. In a busy season, no more than 3 rest weeks in a row. If they name a book, one chapter a week is plenty.
6. Need a kind of work that isn't in `activities.json`? Add it there in the same pull request: an id, a name, and a `done` line anyone could check.
7. Write the whole `weeks.json` file: keep the weeks already there, use Mondays only, and put their call sign in `set_by`. Show it and get a yes.
8. New file: `https://github.com/RuntimeRepublic/Team-Registry/new/main?filename=teams/<slug>/weeks.json`. Existing file: `https://github.com/RuntimeRepublic/Team-Registry/edit/main/teams/<slug>/weeks.json`. They paste it, then **Commit changes** > **Create a new branch and start a pull request** > **Propose changes** > **Create pull request**. If the checker flags something, help them fix it in the same pull request.

**Last step, always:** give the four finish lines from the rules page. This one needs a merge: ask them to send the pull request link to a second team member to check. The plan updates within the hour after it's merged.
