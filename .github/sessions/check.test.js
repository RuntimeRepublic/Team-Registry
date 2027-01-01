'use strict';
const test = require('node:test');
const assert = require('node:assert');
const path = require('path');
const { checkSession, checkSessions } = require('./check.js');

const good = {
  format: 'session/1', id: 'us-congress-120', name: '120th Congress', kind: 'legislature', from: '2027-01-03', to: '2029-01-03', checked: '2026-12-31',
  sources: ['https://www.congress.gov/'],
  calendar: [{ date: '2027-01-03', what: 'Convenes', chamber: 'both', verified: true, source: 'https://www.house.gov/legislative-activity' }],
  controls: [{ name: 'U.S. Constitution', level: 'constitution', link: 'https://www.archives.gov/founding-docs/constitution-transcript' }],
};

test('a good session passes', () => assert.deepStrictEqual(checkSession(good), []));
test('a verified date needs an official source', () => {
  const s = JSON.parse(JSON.stringify(good));
  s.calendar[0].source = 'https://example.com/';
  assert.ok(checkSession(s).some((p) => p.includes('official source')));
});
test('unofficial sources are refused', () => {
  assert.ok(checkSession({ ...good, sources: ['https://en.wikipedia.org/'] }).some((p) => p.startsWith('sources')));
});
test('the files in sessions/ pass', () => assert.deepStrictEqual(checkSessions(path.join(__dirname, '..', '..')), []));
