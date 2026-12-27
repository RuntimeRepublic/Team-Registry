'use strict';
const assert = require('node:assert/strict');
const test = require('node:test');
const path = require('path');
const R = require('./build.js');
const root = path.join(__dirname, '..', '..');

test('ideas: only this team, sorted by votes, tag removed', () => {
  const d = [
    { title: '[team-america] Ask cosponsors', url: 'u1', author: { login: 'a' }, upvoteCount: 1, comments: { totalCount: 2 }, createdAt: '2026-12-20T00:00:00Z' },
    { title: '[Team-America] Postcards', url: 'u2', author: { login: 'b' }, upvoteCount: 3, comments: { totalCount: 0 }, createdAt: '2026-12-21T00:00:00Z' },
    { title: '[other] Nope', url: 'u3', upvoteCount: 9, createdAt: '2026-12-21T00:00:00Z' }
  ];
  const i = R.ideasFor('team-america', d);
  assert.deepEqual(i.map((x) => x.title), ['Postcards', 'Ask cosponsors']);
  assert.equal(i[1].replies, 2);
});

test('calendar: upcoming only, in order', () => {
  const c = { events: [{ date: '2028-04-15', title: 'b' }, { date: '2026-01-01', title: 'old' }, { date: '2027-01-03', title: 'a' }] };
  assert.deepEqual(R.upcoming(c, '2026-12-25').map((e) => e.title), ['a', 'b']);
});

test('registry: real Team America folder builds, story split into paragraphs, days left counted', () => {
  const reg = R.build({ root, activities: { 'team-america': { format: 'activity/1', onboarding: [{ login: 'x' }], counts: { news: 1 }, events: [], updated: '2026-12-25' } }, discussions: [], today: '2026-12-25' });
  const t = reg.teams.find((x) => x.slug === 'team-america');
  assert.ok(t.story.length >= 1 && t.story.length <= 3);
  assert.equal(t.days_left, R.daysLeft('2028-04-15', '2026-12-25'));
  assert.equal(t.activity.onboarding.length, 1);
  assert.deepEqual(t.controls, ['all']);
  assert.deepEqual(t.record, [1]);
  assert.equal(t.bills[0].id, 'H.R. 25');
  assert.equal(t.seats, 9);
});

test('members: approved call signs only, keyed by login', () => {
  const m = R.readMembers(root);
  assert.equal(m.jhodges07, 'Longbow');
  const reg = R.build({ root, activities: {}, discussions: [], today: '2026-12-25' });
  assert.equal(reg.members.jhodges07, 'Longbow');
});
