# Session groups and term groups (session/1)

**Status:** version 1, 2026-12-31 (James, claude/Session-Groups-Brainstorm.md and claude/Executive-Groups-Brainstorm.md).

A **session group** follows one legislature for one two-year term (the 120th Congress, the Kansas Legislature 2027–2028). A **term group** follows one executive branch for one term of office (the White House 2025–2029, the Kansas Governor and statewide officers 2027–2031). Legislative and executive groups stay separate.

Each file here is one group. BlueprintLiberty.com shows it at `/session/<id>/` with tabs: Overview, Calendar (House, Senate, Both, Committees), Committees, Caucuses, Offices, Controls and Groups. The Bill Watch menu lists them.

## Rules
1. **One group per two-year term (legislature) or per term of office (executive).** When it ends it becomes **history**: read-only, kept for the record.
2. **Official sources only** (.gov). A date not yet confirmed on an official page is `"verified": false` and shows as UNVERIFIED.
3. **Control documents** list what governs the body: the U.S. Constitution, the state constitution, each chamber's rules, joint rules, and the AGCL Control Documents as our rating standard (not law).
4. **Research is credited:** `researched_by` is the call sign of the member who checked it, with `checked` as the date. Anything not researched yet says so (`"researched": false`) instead of guessing.
5. **Coverage:** `coverage` says how many active watchers make each kind of office "covered" (then we stop recruiting for it). Congress members 5, the White House 10 (decided); the others are suggestions until a team vote.
6. **Call signs only.** No personal data.

## Fields
`format` (`session/1`), `id` (file name), `name`, `kind` (`legislature` or `executive`), `place` (`US`, `KS`), `from`, `to`, `checked`, `researched_by`, `status` (`upcoming`, `active`, `history`), `note`, `sources`, `coverage`, `calendar` [{date, what, chamber (house, senate, both, committee, executive), verified, source}], `controls` [{name, level (constitution, rules, joint-rules, statute, order), governs, link, note}], `committees` [{name, chamber (house, senate, joint), why, members [call-sign-free public names of members], researched, link}], `caucuses` (same shape as committees), `offices` [{id, title, holder, researched}] for executive groups, `groups` (the Team-Registry repos that work in this session).

## How to change one
Open the file on GitHub, **Edit**, then **Commit changes** > **Create a new branch and start a pull request**. A second member checks the sources. Or paste this into your AI:

```
Read https://raw.githubusercontent.com/RuntimeRepublic/Team-Registry/main/sessions/README.md. Help me add one fact to one session file from an official .gov source, one step at a time. Show me the change before I save it.
```

Checker: `node .github/check/check.js .` (runs on every pull request).
