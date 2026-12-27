# Seasons: what counts as work, week by week

Each government has its own calendar, so each team's work changes with the season. A week can need one action, more than one, or none.

## Who decides, in order

1. **The team's own week** (`teams/<slug>/weeks.json`). Members who know the work set the standard for their team. If a week is listed there, it wins.
2. **The season** (`seasons/<government>.json`), shared by every team that follows it. A team lists its seasons in `team.json`: `"seasons": ["kansas-legislature"]`. If a team follows two, the busier one sets the pace and both work lists count.
3. **The base rule**, for a team with no season: 1 action a week, and any work in `activities.json` counts.

Items marked `always` in `activities.json` (a second check, a letter, a team vote, helping a member) count in every week.

## Pace

| Pace | Needed |
|---|---|
| `weekly` | 1 action a week |
| `monthly` | 1 action a month, due in the week that has the month's first Monday. The other weeks are rest weeks |
| `rest` | Nothing |

- **Work in a rest week still counts,** and covers the next week that needs an action.
- **The minimum:** in a busy season a team can set at most 3 rest weeks in a row.
- **Unconfirmed dates never hurt anyone.** A season with `"verified": false` slows to the monthly pace at its `recheck` date until someone confirms it from an official source.

## Setting a team's weeks

`teams/<slug>/weeks.json`:

```json
{
  "format": "weeks/1",
  "weeks": [
    { "week": "2027-02-22", "minimum": 0, "set_by": "YourCallSign", "note": "Rest after Turnaround." },
    { "week": "2027-07-05", "minimum": 1, "counts": ["reading"], "set_by": "YourCallSign", "note": "Read one chapter of an economics book from the team's list." }
  ]
}
```

`week` is always a Monday. Weeks run Monday to Sunday, Central time. One member proposes it by pull request and a second member checks it before it's merged.

## Adding a government (this is how it scales)

Copy a file in this folder, change the dates and list official sources. No code changes. Every team that names it in `team.json` follows it. The checker catches gaps, overlaps, bad dates and unknown work types.

## The plan an AI reads

The registry bot turns all of this into one small file per team, covering 13 weeks: `data/week-plan/<slug>.json`.

## Logging work

One issue here for each piece of work, titled `WORK [team-slug] activity-id: short title`. It names the team and the kind of work. [prompts/my-week.md](../prompts/my-week.md) does this for you.

## Where this stands

The files, checks, plans and prompts work now. The website's Calendar tab and the member dots do not read them yet: the dots still treat every week the same.
