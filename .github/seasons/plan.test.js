'use strict';
const assert = require('node:assert/strict');
const test = require('node:test');
const path = require('path');
const P = require('./plan.js');
const root = path.join(__dirname, '..', '..');
const at = (today, slug, week) => P.build({ root, today }).find((t) => t.slug === slug).weeks.find((w) => w.week === week);
const F = (seasons) => ({ format: 'season/1', id: 'x', name: 'X', checked: '2026-12-26', sources: ['https://a.gov'], seasons });
const ids = new Set(['a', 'b']);

test('real files pass every check', () => assert.deepEqual(P.checkSeasons(root), []));
test('Kansas Tax Watch: rest, get ready, then in session', () => {
  assert.equal(at('2026-12-28', 'kansas-tax-watch', '2026-12-28').rest, true);
  assert.equal(at('2026-12-28', 'kansas-tax-watch', '2027-01-04').minimum, 1);
  const s = at('2026-12-28', 'kansas-tax-watch', '2027-01-11');
  assert.match(s.season, /In session/); assert.equal(s.minimum, 1);
  assert.ok(s.counts.includes('bill-card') && s.counts.includes('letter') && !s.counts.includes('reading'));
});
test('quieter pace: one action, in the first week of the month; the rest are rest weeks', () => {
  const m = ['2027-06-07', '2027-06-14', '2027-06-21', '2027-06-28', '2027-07-05'].map((w) => at('2027-06-07', 'kansas-tax-watch', w).minimum);
  assert.deepEqual(m, [1, 0, 0, 0, 1]);
});
test('unconfirmed dates slow down at the recheck date', () => {
  assert.equal(at('2027-03-22', 'kansas-tax-watch', '2027-03-22').minimum, 1);
  assert.equal(at('2027-03-22', 'kansas-tax-watch', '2027-04-12').minimum, 0);
  assert.match(at('2027-03-22', 'kansas-tax-watch', '2027-04-12').note, /not been confirmed/);
});
test('a team that follows two seasons uses the busier one', () => {
  const w = at('2027-01-18', 'team-kansas', '2027-01-18'); // Legislature busy, local taxes quiet
  assert.equal(w.minimum, 1); assert.ok(w.counts.includes('bill-card') && w.counts.includes('budget-read'));
});
test("a team's own week wins; always-items still count", () => {
  const w = P.planWeek({ week: '2027-01-11', seasons: [F([{ id: 's', name: 'S', from: '2027-01-01', to: '2027-02-01', pace: 'weekly', verified: true, counts: ['a'], note: 'n' }])], own: { week: '2027-01-11', minimum: 0, counts: ['b'], note: 'Read this week', set_by: 'Longbow' }, always: ['z'], all: [] });
  assert.equal(w.rest, true); assert.deepEqual(w.counts, ['b', 'z']); assert.equal(w.set_by, 'Longbow'); assert.equal(w.note, 'Read this week');
});
test('no season = base rule: 1 a week, everything counts', () => {
  const w = P.planWeek({ week: '2027-01-11', seasons: [], own: null, always: ['a'], all: ['a', 'b'] });
  assert.equal(w.minimum, 1); assert.deepEqual(w.counts, ['a', 'b']);
});
test('checks: gaps, bad dates, unknown work, missing recheck', () => {
  const p = P.seasonProblems(F([{ id: 's', name: 'S', from: '2027-01-01', to: '2027-02-01', pace: 'weekly', verified: false, counts: ['nope'] }, { id: 't', name: 'T', from: '2027-02-03', to: '2027-02-30', pace: 'x', verified: true, counts: [] }]), 'x.json', ids).join(' ');
  for (const r of [/recheck/, /nope/, /real dates/]) assert.match(p, r);
  assert.match(P.seasonProblems(F([{ id: 's', name: 'S', from: '2027-01-01', to: '2027-02-01', pace: 'rest', verified: true, counts: [] }, { id: 't', name: 'T', from: '2027-02-03', to: '2027-03-01', pace: 'rest', verified: true, counts: [] }]), 'x.json', ids).join(' '), /No gaps/);
});
test('checks: team weeks need Mondays, call signs, and no long rest in a busy season', () => {
  const wk = (n, min) => ({ week: P.add('2027-01-11', 7 * n), minimum: min, set_by: 'Longbow' });
  const f = (weeks, busy = true) => P.weeksProblems({ format: 'weeks/1', weeks }, ids, () => busy);
  assert.deepEqual(f([0, 1, 2].map((n) => wk(n, 0))), []);
  assert.match(f([0, 1, 2, 3].map((n) => wk(n, 0))).join(), /more than 3 rest weeks/);
  assert.deepEqual(f([0, 1, 2, 3].map((n) => wk(n, 0)), false), []);
  assert.match(f([{ week: '2027-01-12', minimum: 9, counts: ['zz'], set_by: 'Jim H' }]).join(), /Monday.*0 \(rest\) to 5.*zz.*call sign/s);
});
test('published file: valid JSON, small enough for any AI', () => {
  for (const p of P.build({ root, today: '2027-01-11' })) { const s = P.text(p); assert.deepEqual(JSON.parse(s), JSON.parse(JSON.stringify(p))); assert.ok(s.length < 16000, `${p.slug} ${s.length}`); }
});
