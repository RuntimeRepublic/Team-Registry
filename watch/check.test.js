'use strict';
const test = require('node:test');
const assert = require('node:assert');
const { check } = require('./check.js');
const duty = require('./examples/duty-bill.json');
const report = require('./examples/report-bill.json');
const clone = (o) => JSON.parse(JSON.stringify(o));

test('examples pass', () => {
  assert.deepStrictEqual(check(duty), []);
  assert.deepStrictEqual(check(report), []);
});
test('an open duty has no human and no AI yet', () => {
  const d = clone(duty); d.status = 'open'; d.human = null; d.ai = { type: null, mode: null };
  assert.deepStrictEqual(check(d), []);
  d.human = 'Longbow';
  assert.ok(check(d).some((m) => m.includes('open duty')));
});
test('scope needs its target fields', () => {
  const d = clone(duty); d.scope = 'committee'; d.target = { chamber: 'house' };
  assert.ok(check(d).some((m) => m.includes('target.committee')));
});
test('unknown watches value and bad AI type fail', () => {
  const d = clone(duty); d.watches = 'US-everything'; d.ai.type = 'robot';
  const e = check(d);
  assert.ok(e.some((m) => m.startsWith('watches')) && e.some((m) => m.startsWith('ai.type')));
});
test('report week must be a Monday and sources https', () => {
  const r = clone(report); r.week = '2027-01-05'; r.items[0].source = 'http://example.com';
  const e = check(r);
  assert.ok(e.some((m) => m.startsWith('week')) && e.some((m) => m.includes('source')));
});
test('the checker of a report is not its author', () => {
  const r = clone(report); r.checked_by = 'Longbow';
  assert.ok(check(r).some((m) => m.includes('different person')));
});
test('personal data is refused', () => {
  const r = clone(report); r.items[0].what = 'Call me at 316-555-1212';
  assert.ok(check(r).some((m) => m.includes('phone')));
});
test('an office watch passes and needs a good office ID', () => {
  const d = require('./examples/duty-office.json');
  assert.deepStrictEqual(check(d), []);
  const bad = clone(d); bad.target.office = 'KS 04';
  assert.ok(check(bad).some((p) => p.startsWith('target.office')));
  const none = clone(d); delete none.target.office;
  assert.ok(check(none).some((p) => p.includes('target.office is required')));
});
