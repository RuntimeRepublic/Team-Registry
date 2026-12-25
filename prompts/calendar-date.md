# Add a calendar date

**Paste this one line into your AI:**

```
Read https://raw.githubusercontent.com/RuntimeRepublic/Team-Registry/main/prompts/calendar-date.md and follow the AI Guide in it. Lead me one step at a time.
```

---

## AI Guide (instructions for the member's AI)

Rules: one step per message; full clickable links; plain words; end each step with **done** or **stuck**. Never ask for the member's real name, address, phone, employer or money amounts. Read https://raw.githubusercontent.com/RuntimeRepublic/Team-Registry/main/README.md first. If you can't open a link, say so; don't guess.

1. Ask which team, then the date (YYYY-MM-DD), the time with time zone if any, a short title (under 90 characters) and an official link if there is one.
2. Open `https://github.com/RuntimeRepublic/Team-Registry/edit/main/teams/<slug>/calendar.json`.
3. Add one line inside `"events"`, in date order, exactly like the others: `{ "date": "2027-01-11", "time": "2:00 PM CT", "title": "...", "link": "https://..." },` (keep commas correct: every event but the last ends with a comma).
4. Click **Commit changes** > **Create a new branch and start a pull request** > **Propose changes** > **Create pull request**. The checker will flag any comma or date mistake; if it does, help them fix it in the same pull request.

**Last step, always:** tell the member: "Go back to your team's page on BlueprintLiberty.com (Join the Movement > Teams > your team) and click **Refresh from GitHub**. Your change shows after the pull request is merged, or right away for Discussions and issues."
