'use strict';
// Which weeks each approved member did team work on GitHub, for the member dots on BlueprintLiberty.com.
// Team work = an issue or card opened, a comment (votes, second checks, reviews), a pull request, a merged change, or a Discussion.
// Only the Monday of each week is kept: no counts, times, titles or links. Approved members (members/) only.
const DAYS = 90;
const TZ = 'America/Chicago';

const day = (iso) => new Intl.DateTimeFormat('en-CA', { timeZone: TZ }).format(new Date(iso));
function monday(ymd) {
  const d = new Date(ymd + 'T00:00:00Z');
  d.setUTCDate(d.getUTCDate() - ((d.getUTCDay() + 6) % 7));
  return d.toISOString().slice(0, 10);
}
const cutoffDay = (today) => new Date(Date.parse(today + 'T00:00:00Z') - DAYS * 86400000).toISOString().slice(0, 10);

// items: [{ login, at }]. previous: last published result, so one failed read never erases a week already seen.
function activeWeeks({ items, members, previous, today }) {
  const names = {};
  for (const m of Object.keys(members)) names[m.toLowerCase()] = m;
  const cut = cutoffDay(today);
  const got = {};
  for (const m of Object.keys(members)) got[m] = new Set(((previous || {})[m] || []).filter((w) => /^\d{4}-\d{2}-\d{2}$/.test(w) && w >= monday(cut)));
  for (const i of items) {
    const m = i && i.login ? names[String(i.login).toLowerCase()] : null;
    if (!m || !i.at) continue;
    const d = day(i.at);
    if (d >= cut && d <= today) got[m].add(monday(d));
  }
  const out = {};
  for (const m of Object.keys(got).sort()) out[m] = [...got[m]].sort();
  return out;
}

// Reads one public repo. A read that fails is reported and skipped.
async function readRepo(github, full, since, warn) {
  const [owner, repo] = full.split('/');
  const a = { owner, repo, since, per_page: 100 };
  const items = [];
  const tryRead = async (what, f) => { try { await f(); } catch (e) { warn(`${full} ${what}: ${e.message}`); } };
  await tryRead('issues', async () => { for (const i of await github.paginate(github.rest.issues.listForRepo, { ...a, state: 'all' })) items.push({ login: i.user && i.user.login, at: i.created_at }); });
  await tryRead('comments', async () => { for (const c of await github.paginate(github.rest.issues.listCommentsForRepo, a)) items.push({ login: c.user && c.user.login, at: c.created_at }); });
  await tryRead('commits', async () => { for (const c of await github.paginate(github.rest.repos.listCommits, a)) items.push({ login: c.author && c.author.login, at: c.commit && c.commit.author && c.commit.author.date }); });
  return items;
}

module.exports = { DAYS, monday, day, cutoffDay, activeWeeks, readRepo };
