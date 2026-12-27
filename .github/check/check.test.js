'use strict';
const assert = require('node:assert/strict');
const test = require('node:test');
const C = require('./check.js');

test('story: 3 paragraphs ok, 4 flagged, long flagged', () => {
  assert.deepEqual(C.storyProblems('a\n\nb\n\nc'), []);
  assert.match(C.storyProblems('a\n\nb\n\nc\n\nd')[0], /4 paragraphs/);
  assert.match(C.storyProblems('w '.repeat(300))[0], /300 words/);
});

test('team: slug must match folder; level checked', () => {
  const ok = { slug: 'x-team', name: 'X', level: 'state', repo: 'A/B', topics: ['tax'] };
  assert.deepEqual(C.teamProblems(ok, 'x-team'), []);
  assert.ok(C.teamProblems({ ...ok, level: 'galaxy' }, 'x-team').length);
  assert.ok(C.teamProblems(ok, 'other').length);
  assert.deepEqual(C.teamProblems({ ...ok, controls: ['all'], record: [1], bills: [{ id: 'H.R. 25', stages: [1] }], seats: 9, not_covered: 'Spending.' }, 'x-team'), []);
  assert.ok(C.teamProblems({ ...ok, controls: ['AGCL-00Z'] }, 'x-team').length);
  assert.ok(C.teamProblems({ ...ok, record: [6] }, 'x-team').length);
  assert.ok(C.teamProblems({ ...ok, seats: 0 }, 'x-team').length);
});

test('calendar and state shapes', () => {
  assert.deepEqual(C.calendarProblems({ events: [{ date: '2027-01-11', title: 'Session starts', link: 'https://x' }] }), []);
  assert.ok(C.calendarProblems({ events: [{ date: '1/11/27', title: '' }] }).length >= 2);
  assert.deepEqual(C.stateProblems({ measures: [{ name: 'Seats', now: 2, target: 13, by: '2027-06-30' }] }), []);
  assert.ok(C.stateProblems({ measures: [{ name: 'Seats', now: 'two', target: 13 }] }).length);
});

test('member files: login matches file, call sign shape', () => {
  const ok = { format: 'member/1', login: 'jhodges07', callsign: 'Longbow', approved: '2026-12-25' };
  assert.deepEqual(C.memberProblems(ok, 'jhodges07.json'), []);
  assert.ok(C.memberProblems({ ...ok, login: 'someone' }, 'jhodges07.json').length);
  assert.ok(C.memberProblems({ ...ok, callsign: 'Long bow' }, 'jhodges07.json').length);
  assert.ok(C.memberProblems({ ...ok, callsign: 'LB' }, 'jhodges07.json').length);
  assert.deepEqual(C.memberProblems({ ...ok, approved: '' }, 'jhodges07.json'), []);
});

test('member files: duplicate call signs flagged, capitals ignored', () => {
  const fs = require('fs'); const os = require('os'); const path = require('path');
  const d = fs.mkdtempSync(path.join(os.tmpdir(), 'reg-'));
  fs.mkdirSync(path.join(d, 'teams')); fs.mkdirSync(path.join(d, 'members'));
  fs.writeFileSync(path.join(d, 'members', 'aaa.json'), JSON.stringify({ format: 'member/1', login: 'aaa', callsign: 'Longbow' }));
  fs.writeFileSync(path.join(d, 'members', 'bbb.json'), JSON.stringify({ format: 'member/1', login: 'bbb', callsign: 'LongBow' }));
  assert.match(C.checkAll(d).join('\n'), /already used/);
});

test('the real repo files pass', () => {
  assert.deepEqual(C.checkAll(require('path').join(__dirname, '..', '..')), []);
});

test('posts: a good post passes; no rating, no post', () => {
  const good = '---\ntitle: Committee moves a bill\ntype: finding\nrating: toward\ncontrol: AGCL Point 07\nsources:\n  - https://www.kslegislature.gov/\nauthor: Longbow\n---\nThe committee passed it.\n';
  assert.deepEqual(C.postProblems(good, '2027-01-15-committee-moves-bill.md'), []);
  assert.ok(C.postProblems(good.replace('rating: toward\n', ''), '2027-01-15-x-y-z.md').some((m) => /No rating, no post/.test(m)));
  assert.ok(C.postProblems(good.replace('  - https://www.kslegislature.gov/\n', ''), '2027-01-15-x-y-z.md').some((m) => /sources/.test(m)));
  assert.ok(C.postProblems(good.replace('AGCL Point 07', 'my opinion'), '2027-01-15-x-y-z.md').some((m) => /control/.test(m)));
  assert.ok(C.postProblems(good, 'bad name.md').length);
  assert.ok(C.postProblems(good.replace('The committee', 'Mail a@b.com. The committee'), '2027-01-15-x-y-z.md').some((m) => /email/.test(m)));
  assert.ok(C.postProblems(good.replace('type: finding', 'type: correction'), '2027-01-15-x-y-z.md').some((m) => /corrects/.test(m)));
});
