# Members: call signs

Each Runtime Republic member has one file here: `members/<github-username>.json`.

```json
{
  "format": "member/1",
  "login": "your-github-username",
  "callsign": "YourCallSign",
  "approved": "YYYY-MM-DD"
}
```

- **The call sign is the member's name everywhere.** BlueprintLiberty.com copies it onto the member's profile name, and the profile Name box is locked.
- **Rules:** 3 to 20 letters and digits; no spaces; no real names; each one unique across all teams (the check ignores capitals, so "Longbow" and "LongBow" count as the same). Capitals are kept exactly as written.
- **Website users who aren't on a team yet** hold their call sign on BlueprintLiberty.com, typed at sign-up. Use the same one here. If two people end up with the same call sign, Tools > Team Sync on the website lists it, and the one approved here wins.
- **How to add or change one:** open a pull request. A team admin approves it by merging.
- **Public:** this repo is public, so a call sign here is linked to the member's GitHub username for anyone to see. The website still shows call signs only to signed-in team members.
- **Team member on the website** = a call sign here **and** a place on at least one team roster (the team repo's `members/` folder). Everyone else on the website is a Member at large.

## Member dots

`data/registry.json` lists the weeks (by their Monday) in which each approved member did team work on GitHub in the last 90 days: a card or issue, a comment (votes, second checks), a pull request, a merged change or a Discussion. It holds no counts, times or titles. The website turns those weeks into the dot signed-in team members see on the map.

To start, paste the line in [prompts/join-a-team.md](../prompts/join-a-team.md) into your AI.
