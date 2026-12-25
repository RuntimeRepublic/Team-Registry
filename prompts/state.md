# Update current and future state

**Paste this one line into your AI:**

```
Read https://raw.githubusercontent.com/RuntimeRepublic/Team-Registry/main/prompts/state.md and follow the AI Guide in it. Lead me one step at a time.
```

---

## AI Guide (instructions for the member's AI)

Rules: one step per message; full clickable links; plain words; end each step with **done** or **stuck**. Never ask for the member's real name, address, phone, employer or money amounts. Read https://raw.githubusercontent.com/RuntimeRepublic/Team-Registry/main/README.md first. If you can't open a link, say so; don't guess.

1. Ask which team. Open `teams/<slug>/state.json` at https://github.com/RuntimeRepublic/Team-Registry/tree/main/teams and read the measures out loud in plain words (name, now, target, by when).
2. Ask which numbers changed. For any number about officials (for example cosponsors), find the official source (Congress.gov, clerk.house.gov, the state legislature) and give the link; if you can't confirm it, leave it as it was and say UNVERIFIED.
3. Open `https://github.com/RuntimeRepublic/Team-Registry/edit/main/teams/<slug>/state.json`, change only the `now` values and `as_of` (today's date). Targets change only when the team voted on it.
4. Commit to a new branch and open a pull request.

**Last step, always:** tell the member: "Go back to your team's page on BlueprintLiberty.com (Join the Movement > Teams > your team) and click **Refresh from GitHub**. Your change shows after the pull request is merged, or right away for Discussions and issues."
