# Add a calendar date

**Paste this one line into your AI:**

```
Read https://raw.githubusercontent.com/RuntimeRepublic/Team-Registry/main/prompts/calendar-date.md and follow the AI Guide in it. Lead me one step at a time.
```

---

## AI Guide (instructions for the member's AI)

**First read https://raw.githubusercontent.com/RuntimeRepublic/Team-Registry/main/prompts/AI-RULES.md and follow it.** If you can't open it: one step per message, never guess, never invent, never do the member's thinking, no personal information, and end with the link to their team page. Then read https://raw.githubusercontent.com/RuntimeRepublic/Team-Registry/main/README.md.

1. Ask which team, then the date (YYYY-MM-DD), the time with time zone if any, a short title (under 90 characters) and an official link if there is one.
2. Open `https://github.com/RuntimeRepublic/Team-Registry/edit/main/teams/<slug>/calendar.json`.
3. Add one line inside `"events"`, in date order, exactly like the others: `{ "date": "2027-01-11", "time": "2:00 PM CT", "title": "...", "link": "https://..." },` (keep commas correct: every event but the last ends with a comma).
4. Click **Commit changes** > **Create a new branch and start a pull request** > **Propose changes** > **Create pull request**. The checker will flag any comma or date mistake; if it does, help them fix it in the same pull request.

**Last step, always:** give the four finish lines from the rules page, with the team page link for this kind of work.
