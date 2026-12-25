# Team Posting Policy (v1)

Team posts are reviewed team work, not chat. Discussion happens on the GitHub pull request or issue card. The website shows merged posts; it has no comments.

The system works without the website. Every post is a plain file in GitHub that anyone can read. The website is the face and registry of the movement, and one of several readers.

## The rules

1. **No rating, no post.** Every post is rated by one question: *does it move the current condition closer to the ideal?*
   - ▲ **toward**: moves the condition toward the ideal
   - ■ **no-change**: leaves it where it is
   - ▼ **away**: moves it away from the ideal

   The rating names the control it is measured against (for example AGCL Point 07, NBBF CONTROL 11, or a team rule). A news story about a bill or a committee is always rated.
2. **Source first (AGCL 00B).** Every fact links to the official record: the bill page, the journal, the agenda, the filing, the budget. An AI summary is never the source. Anything not checked is labeled UNVERIFIED in the text.
3. **Judge actions, not people.** Rate votes, bills, budgets and decisions. Never a person's character.
4. **The same standard for everyone.** Every party, official and candidate is rated against the same controls.
5. **One issue per post.** About 400 words at most.
6. **Call signs only.** No private citizens' names, home addresses, parcel numbers, personal dollar amounts, emails or phone numbers.
7. **Corrections are public.** A mistake is fixed with a new post of type `correction` that names the post it fixes. Nothing is quietly deleted.
8. **No endorsements.** Posts never tell anyone how to vote for or against a candidate. (Campaign Watch reports filings and records only.)

## The clearing house: a human reads everything

- Anyone can draft a post, including an AI running a scheduled task.
- A draft becomes a pull request whose title starts with **`Post:`**. The list of open `Post:` pull requests is the clearing house.
- A **second human team member** reads it, checks the sources and the rating, and merges it. The merge is the approval. Nothing posts without it.
- An automatic check blocks a post with no rating, no control named, no source link, a bad file name or an email address.

Open clearing house: https://github.com/RuntimeRepublic/Team-Registry/pulls?q=is%3Apr+is%3Aopen+in%3Atitle+Post%3A

## Where posts go

`teams/<team-slug>/posts/YYYY-MM-DD-short-title.md`. Copy [POST-TEMPLATE.md](POST-TEMPLATE.md).

## Post types

| Type | Use it for |
|---|---|
| `finding` | A sourced fact the team found: a vote, a filing, a budget line |
| `weekly-report` | What the team watched this week and what changed |
| `action` | One ask for members: a hearing, a letter card, a deadline |
| `win` | Something that moved toward the goal |
| `correction` | Fixes an earlier post (add `corrects:` with that post's file name) |

## Rating with AI

Use [prompts/rate-a-post.md](prompts/rate-a-post.md) with any AI to draft the rating. The human checker confirms or changes it before merging.
