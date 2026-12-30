# New county team (automatic repo)

**Use:** Actions > **New county team** > Run workflow. Type the state (CA), the county (Riverside) and the first admin's call sign. The Action:

1. creates `RuntimeRepublic/Team-<ST>-<County>-County` (private by default) with the starter files in `templates/team-repo/`;
2. writes `teams/team-<county>-county/` here and opens a pull request. Set `"approved"` to the date and merge to approve the team. Team Sync then builds the BlueprintLiberty.com group.

**One-time setup (James):**

1. GitHub > your picture > Settings > Developer settings > Personal access tokens > **Fine-grained tokens** > Generate new token.
   - Resource owner: **RuntimeRepublic**. Expiration: 1 year (set a reminder to renew).
   - Repository access: **All repositories**.
   - Repository permissions: **Administration: Read and write**, **Contents: Read and write**. Nothing else.
   - If the org asks for approval, approve it in RuntimeRepublic > Settings > Personal access tokens.
2. Copy the token once, straight into Team-Registry > Settings > Secrets and variables > Actions > **New repository secret**, named `TEAM_REPO_TOKEN`. Never paste it in chat, a file or a screenshot.
3. Team-Registry > Settings > Actions > General > Workflow permissions: check **Allow GitHub Actions to create and approve pull requests**.

Edit the starter files in `templates/team-repo/`. `{{NAME}}`, `{{PLACE}}`, `{{ST}}`, `{{DATE}}` and the others are filled in for each team.
