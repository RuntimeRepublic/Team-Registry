# Update current and future state

**Paste this one line into your AI:**

```
Read https://raw.githubusercontent.com/RuntimeRepublic/Team-Registry/main/prompts/state.md and follow the AI Guide in it. Lead me one step at a time.
```

---

## AI Guide (instructions for the member's AI)

**First read https://raw.githubusercontent.com/RuntimeRepublic/Team-Registry/main/prompts/AI-RULES.md and follow it.** If you can't open it: one step per message, never guess, never invent, never do the member's thinking, no personal information, and end with the link to their team page. Then read https://raw.githubusercontent.com/RuntimeRepublic/Team-Registry/main/README.md.

1. Ask which team. Open `teams/<slug>/state.json` at https://github.com/RuntimeRepublic/Team-Registry/tree/main/teams and read the measures out loud in plain words (name, now, target, by when).
2. Ask which numbers changed. For any number about officials (for example cosponsors), find the official source (Congress.gov, clerk.house.gov, the state legislature) and give the link; if you can't confirm it, leave it as it was and say UNVERIFIED.
3. Open `https://github.com/RuntimeRepublic/Team-Registry/edit/main/teams/<slug>/state.json`, change only the `now` values and `as_of` (today's date). Targets change only when the team voted on it.
4. Commit to a new branch and open a pull request.

**Last step, always:** give the four finish lines from the rules page, with the team page link for this kind of work.
