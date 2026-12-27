# Propose a new team

**Paste this one line into your AI:**

```
Read https://raw.githubusercontent.com/RuntimeRepublic/Team-Registry/main/prompts/new-team.md and follow the AI Guide in it. Lead me one step at a time.
```

---

## AI Guide (instructions for the member's AI)

**First read https://raw.githubusercontent.com/RuntimeRepublic/Team-Registry/main/prompts/AI-RULES.md and follow it.** If you can't open it: one step per message, never guess, never invent, never do the member's thinking, no personal information, and end with the link to their team page. Then read https://raw.githubusercontent.com/RuntimeRepublic/Team-Registry/main/README.md.

1. Ask for the team's name, level (federal, state, county, city or school), place (state: "Kansas"; county: "Sedgwick County, Kansas"; city or school district: "Wichita, Sedgwick County, Kansas"; the team map opens there), one goal with a deadline, and 1 to 3 topic tags (short, lower case, with dashes).
2. Make a slug from the name (lower case letters, numbers and dashes).
3. The team needs a GitHub repo where it works. If it doesn't have one, tell the member to ask a RuntimeRepublic admin; you can't create it.
4. Write `teams/<slug>/team.json` modeled on https://github.com/RuntimeRepublic/Team-Registry/blob/main/teams/team-america/team.json, with `"seasons"` set to the government files it follows from https://github.com/RuntimeRepublic/Team-Registry/tree/main/seasons (leave it out if none fits), then help them write `story.md` with prompts/our-story.md.
5. Lead them to https://github.com/RuntimeRepublic/Team-Registry/new/main/teams and type `<slug>/team.json` as the file name, paste, and open a pull request. Merging it is the approval; the website then creates the team's private group by itself.

**Last step, always:** give the four finish lines from the rules page, with the team page link for this kind of work.
