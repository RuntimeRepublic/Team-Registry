# Team-Registry

The national registry of Runtime Republic teams. The website (BlueprintLiberty.com, Join the Movement > Teams) reads this repo and shows each team's status. The website is a read-only display; the work happens here on GitHub and in each member's own AI.

## Rule: use what already exists

We don't build what WordPress, BuddyPress or GitHub already do.

| A team needs | Existing tool we use |
|---|---|
| Membership and seats | The team repo's `members/` folder (GitHub), mirrored into a private BuddyPress group |
| Approval of a new team | A pull request here; merging it is the approval |
| Our Story | `teams/<slug>/story.md` (a Markdown file) |
| Calendar | `teams/<slug>/calendar.json`, edited by pull request |
| Brainstorming | GitHub Discussions in this repo ("Ideas" category, with the team's label) |
| Newspaper items | Issues with the `news` label in the team's own repo |
| Current and future state | `teams/<slug>/state.json` (3 to 6 measures: now, target, date) |
| Work log | The team repo's issues, built into `data/activity.json` by its team-card bot |
| Logins, profiles, the website | WordPress and BuddyPress |

## Do the work in your AI (breadcrumb prompts)

Every job has a one-line prompt. Paste it into your AI (Claude, ChatGPT or Grok; free is fine). The AI leads you one step at a time and helps you open the pull request or post on GitHub. When you're done, go back to your team's page on BlueprintLiberty.com and click **Refresh from GitHub** to see your work.

| Job | Prompt |
|---|---|
| Write or update Our Story | [prompts/our-story.md](prompts/our-story.md) |
| Add a calendar date | [prompts/calendar-date.md](prompts/calendar-date.md) |
| Start a brainstorm | [prompts/brainstorm.md](prompts/brainstorm.md) |
| Post a newspaper item | [prompts/news-item.md](prompts/news-item.md) |
| Update current and future state | [prompts/state.md](prompts/state.md) |
| **New here? Your first job (15 minutes)** | [prompts/first-job.md](prompts/first-job.md) |
| See what counts this week and log it | [prompts/my-week.md](prompts/my-week.md) |
| Set your team's weeks | [prompts/set-weeks.md](prompts/set-weeks.md) |
| Add or update a government's seasons | [prompts/add-season.md](prompts/add-season.md) |
| Propose a new team | [prompts/new-team.md](prompts/new-team.md) |

## What's in this repo

| Path | Holds |
|---|---|
| `teams/<slug>/team.json` | Name, level, place, topic tags, goal, repo and folders |
| `teams/<slug>/story.md` | Our Story: why the team formed, 3 paragraphs at most (about 250 words) |
| `teams/<slug>/calendar.json` | Team dates |
| `teams/<slug>/state.json` | Current and future state measures |
| `teams/<slug>/weeks.json` | Weeks the team set for itself (optional) |
| `seasons/` | What counts, and how often, by government and time of year. See [seasons/README.md](seasons/README.md) |
| `data/week-plan/<slug>.json` | Each team's next 13 weeks, built from the two rows above |
| `training/` | One-page training for members, and the test every AI must pass |
| `prompts/AI-RULES.md` | The rules every AI follows, and how every job ends |
| `prompts/` | Breadcrumb prompts for members' AIs |
| `.github/check/` | The checker that runs on every pull request |

No names, addresses or personal data in this repo. Call signs never go here either; the website shows them to signed-in members only.

## The website plugin

`wordpress/blueprint-liberty-team-sync/` is the WordPress plugin that shows this registry on BlueprintLiberty.com (it moved here from Team-America at 0.3.0). `data/registry.json` is built every hour by the registry bot (`.github/registry/`), and right away when team files or Discussions change.

## District maps

`data/districts/<ST>.json` holds official district lines (U.S. House, State Senate, State House, school districts) for each state that has members, built from the U.S. Census Bureau's cartographic boundary files by the **Build district maps** workflow (`.github/districts/`). To add a state, add it to `.github/districts/states.json`. County commission, city council and precinct lines come from county and city GIS offices and will be added county by county.
