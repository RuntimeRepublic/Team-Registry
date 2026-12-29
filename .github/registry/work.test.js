'use strict';
const assert = require('node:assert/strict');
const test = require('node:test');
const W = require('./work.js');
const { day } = require('./weeks.js');
const iss = (o) => ({ title: 'WORK [kansas-tax-watch] second-check: Session start date', user: { login: 'JHodges07' }, created_at: '2026-12-27T03:00:00Z', html_url: 'https://github.com/RuntimeRepublic/Team-Registry/issues/50', number: 50, state: 'open', ...o });
const run = (issues) => W.workFor({ issues, members: { jhodges07: 'Longbow' }, activities: [{ id: 'second-check', name: 'Second check' }], day, cutoff: '2026-10-01' });

test('title: team, kind and title are read; other issues are left alone', () => {
  assert.deepEqual(W.parseTitle('work [Kansas-Tax-Watch] Reading:  Chapter 1 '), { slug: 'kansas-tax-watch', kind: 'reading', title: 'Chapter 1' });
  assert.equal(W.parseTitle('Fix the map'), null); assert.equal(W.parseTitle('WORK second-check: no team'), null);
});
test('work: shows for the right team, in Central time, with its plain name', () => {
  assert.deepEqual(run([iss({})]), { 'kansas-tax-watch': [{ date: '2026-12-26', login: 'JHodges07', type: 'work', text: 'Second check', title: 'Session start date', url: 'https://github.com/RuntimeRepublic/Team-Registry/issues/50' }] });
});
test('work: strangers, pull requests, mistakes and old work are left out', () => {
  assert.deepEqual(run([iss({ user: { login: 'stranger' } }), iss({ pull_request: {} }), iss({ state: 'closed', state_reason: 'not_planned' }), iss({ created_at: '2026-01-01T00:00:00Z' }), iss({ user: null })]), {});
});
test('work: newest first', () => {
  assert.deepEqual(run([iss({ title: 'WORK [a] x: one', number: 1 }), iss({ title: 'WORK [a] x: two', number: 2 })]).a.map((e) => e.title), ['two', 'one']);
});
