'use strict';
// Builds data/registry.json: one status feed for every team, read by BlueprintLiberty.com.
// Inputs: teams/<slug>/ files here, each team repo's data/activity.json, and Discussions titled "[slug] ...".
// GitHub usernames (already public) and approved call signs from members/. No personal data.
const fs = require('fs');
const path = require('path');

const OUT_PATH = 'data/registry.json';

function readTeamFolder(root, slug) {
  const p = path.join(root, 'teams', slug);
  const read = (f) => (fs.existsSync(path.join(p, f)) ? fs.readFileSync(path.join(p, f), 'utf8') : null);
  const json = (f) => { const t = read(f); return t ? JSON.parse(t) : null; };
  const team = json('team.json');
  if (!team) return null;
  const story = (read('story.md') || '').trim().split(/\n\s*\n/).map((s) => s.replace(/\s+/g, ' ').trim()).filter(Boolean).slice(0, 3);
  return { team, story, calendar: json('calendar.json'), state: json('state.json') };
}

function upcoming(calendar, today) {
  const ev = (calendar && Array.isArray(calendar.events)) ? calendar.events : [];
  return ev.filter((e) => e.date >= today).sort((a, b) => a.date.localeCompare(b.date)).slice(0, 12);
}

function ideasFor(slug, discussions) {
  const tag = `[${slug}]`;
  return discussions
    .filter((d) => (d.title || '').toLowerCase().startsWith(tag))
    .map((d) => ({ title: d.title.slice(tag.length).trim(), url: d.url, login: d.author ? d.author.login : null, votes: d.upvoteCount || 0, replies: (d.comments && d.comments.totalCount) || 0, closed: !!d.closed, date: (d.createdAt || '').slice(0, 10) }))
    .sort((a, b) => b.votes - a.votes || b.date.localeCompare(a.date))
    .slice(0, 10);
}

function daysLeft(deadline, today) {
  if (!deadline) return null;
  return Math.round((Date.parse(deadline + 'T00:00:00Z') - Date.parse(today + 'T00:00:00Z')) / 86400000);
}

function buildEntry(folder, activity, discussions, today, work) {
  const t = folder.team;
  return {
    slug: t.slug, name: t.name, level: t.level, place: t.place || '', topics: t.topics || [], goal: t.goal || '',
    deadline: t.deadline || null, days_left: daysLeft(t.deadline, today),
    repo: t.repo, members_path: t.members_path || 'members', roster: t.roster === 'callsign' ? 'callsign' : 'login', status: ['on-track', 'needs-help', 'paused'].includes(t.status) ? t.status : '', activity_path: t.activity_path || 'data/activity.json',
    controls: Array.isArray(t.controls) && t.controls.length ? t.controls : ['all'],
    record: Array.isArray(t.record) ? t.record : [],
    bills: Array.isArray(t.bills) ? t.bills.map((b) => ({ id: String(b.id), stages: Array.isArray(b.stages) ? b.stages : [] })) : [],
    seats: Number.isInteger(t.seats) ? t.seats : null,
    not_covered: typeof t.not_covered === 'string' ? t.not_covered : '',
    watches: Array.isArray(t.watches) ? t.watches.filter((w) => /^([A-Z]{2}-legislature|[A-Z]{2}-(county|city)-[a-z0-9-]+|[A-Z]{2}-usd-[0-9]{3}|[A-Z]{2}-school-[a-z0-9-]+|US-congress|US-executive|US-senate|US-house|US-dept-[a-z]+)$/.test(w)) : [],
    story: folder.story,
    calendar: upcoming(folder.calendar, today),
    state: folder.state || null,
    activity: activity && activity.format === 'activity/1' ? { onboarding: activity.onboarding || [], counts: activity.counts || {}, events: activity.events || [], updated: activity.updated || null } : null,
    ideas: ideasFor(t.slug, discussions),
    work: work || []
  };
}

// login -> call sign, from members/<login>.json (approved files only; a blank "approved" waits for a team admin).
function readMembers(root) {
  const dir = path.join(root, 'members');
  const out = {};
  if (!fs.existsSync(dir)) return out;
  for (const f of fs.readdirSync(dir).filter((x) => x.endsWith('.json')).sort()) {
    let m; try { m = JSON.parse(fs.readFileSync(path.join(dir, f), 'utf8')); } catch (e) { continue; }
    if (m && m.format === 'member/1' && m.login === f.replace(/\.json$/, '') && /^[A-Za-z0-9]{3,20}$/.test(m.callsign || '') && /^\d{4}-\d{2}-\d{2}$/.test(m.approved || '')) out[m.login] = m.callsign;
  }
  return out;
}

function build({ root, activities, discussions, today, active_weeks, work }) {
  const slugs = fs.readdirSync(path.join(root, 'teams')).filter((s) => fs.statSync(path.join(root, 'teams', s)).isDirectory()).sort();
  const teams = [];
  for (const slug of slugs) {
    const f = readTeamFolder(root, slug);
    if (f) teams.push(buildEntry(f, activities[slug] || null, discussions, today, (work || {})[slug]));
  }
  return { format: 'registry/1', updated: today, teams, members: readMembers(root), active_weeks: active_weeks || null, rule: 'GitHub usernames, approved call signs (members/), the weeks each approved member did team work, and public links only; no personal data. The website shows call signs to signed-in team members only. Built automatically; do not edit by hand.' };
}

module.exports = { OUT_PATH, build, readMembers, buildEntry, ideasFor, upcoming, daysLeft, readTeamFolder };
