'use strict';
// Logged work: issues in this repo titled "WORK [team-slug] activity-id: short title".
// Only members with an approved call sign show on the website; anyone else's stays on GitHub.
const TITLE = /^\s*WORK\s*\[([a-z0-9-]+)\]\s*([a-z0-9-]+)\s*:\s*(.+?)\s*$/i;
const MAX = 40;

function parseTitle(title) {
  const m = String(title || '').match(TITLE);
  return m ? { slug: m[1].toLowerCase(), kind: m[2].toLowerCase(), title: m[3].slice(0, 120) } : null;
}

// issues: GitHub issues from this repo. Returns slug -> newest first.
function workFor({ issues, members, activities, day, cutoff }) {
  const ok = new Set(Object.keys(members).map((m) => m.toLowerCase()));
  const names = Object.fromEntries((activities || []).map((a) => [a.id, a.name]));
  const out = {};
  for (const i of issues || []) {
    const p = i && !i.pull_request ? parseTitle(i.title) : null;
    const login = i && i.user ? i.user.login : null;
    if (!p || !login || !ok.has(login.toLowerCase())) continue;
    if (i.state_reason === 'not_planned' || i.state_reason === 'duplicate') continue; // closed as a mistake
    const date = day(i.created_at);
    if (date < cutoff) continue;
    (out[p.slug] = out[p.slug] || []).push({ date, login, type: 'work', text: names[p.kind] || 'Team work', title: p.title, url: i.html_url, n: i.number });
  }
  for (const s of Object.keys(out)) out[s] = out[s].sort((a, b) => b.date.localeCompare(a.date) || b.n - a.n).slice(0, MAX).map(({ n, ...e }) => e);
  return out;
}

module.exports = { parseTitle, workFor };
