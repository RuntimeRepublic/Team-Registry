'use strict';
// Builds data/registry.json: one status feed for every team, read by BlueprintLiberty.com.
// Inputs: teams/<slug>/ files here, each team repo's data/activity.json, and Discussions titled "[slug] ...".
// No call signs or personal data: GitHub usernames only (already public).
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

function buildEntry(folder, activity, discussions, today) {
  const t = folder.team;
  return {
    slug: t.slug, name: t.name, level: t.level, place: t.place || '', topics: t.topics || [], goal: t.goal || '',
    deadline: t.deadline || null, days_left: daysLeft(t.deadline, today),
    repo: t.repo, members_path: t.members_path || 'members', activity_path: t.activity_path || 'data/activity.json',
    story: folder.story,
    calendar: upcoming(folder.calendar, today),
    state: folder.state || null,
    activity: activity && activity.format === 'activity/1' ? { onboarding: activity.onboarding || [], counts: activity.counts || {}, events: activity.events || [], updated: activity.updated || null } : null,
    ideas: ideasFor(t.slug, discussions)
  };
}

function build({ root, activities, discussions, today }) {
  const slugs = fs.readdirSync(path.join(root, 'teams')).filter((s) => fs.statSync(path.join(root, 'teams', s)).isDirectory()).sort();
  const teams = [];
  for (const slug of slugs) {
    const f = readTeamFolder(root, slug);
    if (f) teams.push(buildEntry(f, activities[slug] || null, discussions, today));
  }
  return { format: 'registry/1', updated: today, teams, rule: 'GitHub usernames and public links only; no call signs or personal data. Built automatically; do not edit by hand.' };
}

module.exports = { OUT_PATH, build, buildEntry, ideasFor, upcoming, daysLeft, readTeamFolder };
