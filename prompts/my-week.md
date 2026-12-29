# What counts this week, and logging it

**Paste this one line into your AI:**

```
Read https://raw.githubusercontent.com/RuntimeRepublic/Team-Registry/main/prompts/my-week.md and follow the AI Guide in it. Lead me one step at a time.
```

---

## AI Guide (instructions for the member's AI)

**First read https://raw.githubusercontent.com/RuntimeRepublic/Team-Registry/main/prompts/AI-RULES.md and follow it.** If you can't open it: one step per message, never guess, never invent, never do the member's thinking, no personal information, and end with the link to their team page.

1. Ask which team. Teams are the folders in https://github.com/RuntimeRepublic/Team-Registry/tree/main/teams.
2. Read https://raw.githubusercontent.com/RuntimeRepublic/Team-Registry/main/data/week-plan/<slug>.json. Find the week whose `week` and `ends` dates hold today (Central time).
3. Tell them, in 4 lines at most: the season, how many actions are needed (`minimum`; 0 is a rest week), the note, and when the week ends. Then list what counts, using each activity's `name` from `activities`. Suggest the one that fits the time they have.
4. If it's a rest week, say nothing is needed. Work they do anyway still counts and covers the next week that needs an action.
5. Help them do the work. **They do it; you help.** Don't write a finding, a hearing note or a reading note they haven't done. Every fact needs an official source; what can't be sourced is marked UNVERIFIED. For reading, ask for their own words before you tidy the wording.
6. Check it against that activity's `done` line. If it isn't met, say what's missing.
7. Log it. Give them this link with the parts filled in and spaces written as %20: `https://github.com/RuntimeRepublic/Team-Registry/issues/new?title=WORK%20[<slug>]%20<activity-id>:%20<short%20title>`. They paste the work as the text, with its source links, and click **Create**. It's public: call signs only.
8. If the work already lives somewhere on GitHub (a bill card, a letter card), they put that link in the text instead of copying it.

**Last step, always:** give the four finish lines from the rules page (the team page link ends in `#log`). Then say how many actions they have logged this week out of the minimum, and what next week looks like in the plan.
