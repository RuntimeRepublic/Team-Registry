'use strict';
const assert = require('node:assert/strict');
const test = require('node:test');
const W = require('./weeks.js');
const members = { jhodges07: 'Longbow' };

test('monday: every day of a week gives its Monday', () => {
  assert.equal(W.monday('2026-12-21'), '2026-12-21');
  assert.equal(W.monday('2026-12-27'), '2026-12-21');
  assert.equal(W.monday('2027-01-01'), '2026-12-28');
});
test('weeks: Central time decides the day, capitals ignored, strangers and bots dropped', () => {
  const r = W.activeWeeks({ today: '2026-12-29', members, previous: null, items: [
    { login: 'JHodges07', at: '2026-12-28T03:00:00Z' }, // still Sunday Dec 27 in Kansas
    { login: 'jhodges07', at: '2026-12-24T18:00:00Z' },
    { login: 'someone', at: '2026-12-24T18:00:00Z' }, { login: 'github-actions[bot]', at: '2026-12-24T18:00:00Z' }, { login: null, at: 'x' }] });
  assert.deepEqual(r, { jhodges07: ['2026-12-21'] });
});
test('weeks: a failed read keeps weeks already published; old weeks drop off', () => {
  const r = W.activeWeeks({ today: '2026-12-29', members, items: [], previous: { jhodges07: ['2026-08-03', '2026-12-14'], gone: ['2026-12-14'] } });
  assert.deepEqual(r, { jhodges07: ['2026-12-14'] });
});
test('readRepo: one failed call is reported, the rest still count', async () => {
  const w = [];
  const rest = { issues: { listForRepo: 1, listCommentsForRepo: 2 }, repos: { listCommits: 3 } };
  const paginate = async (f) => { if (f === 2) throw new Error('nope'); return f === 1 ? [{ user: { login: 'a' }, created_at: 't1' }] : [{ author: { login: 'b' }, commit: { author: { date: 't2' } } }, { author: null, commit: {} }]; };
  const i = await W.readRepo({ rest, paginate }, 'o/r', 's', (m) => w.push(m));
  assert.deepEqual(i.map((x) => x.login), ['a', 'b', null]); assert.equal(w.length, 1);
});
