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
});

test('calendar and state shapes', () => {
  assert.deepEqual(C.calendarProblems({ events: [{ date: '2027-01-11', title: 'Session starts', link: 'https://x' }] }), []);
  assert.ok(C.calendarProblems({ events: [{ date: '1/11/27', title: '' }] }).length >= 2);
  assert.deepEqual(C.stateProblems({ measures: [{ name: 'Seats', now: 2, target: 13, by: '2027-06-30' }] }), []);
  assert.ok(C.stateProblems({ measures: [{ name: 'Seats', now: 'two', target: 13 }] }).length);
});

test('the real repo files pass', () => {
  assert.deepEqual(C.checkAll(require('path').join(__dirname, '..', '..')), []);
});
