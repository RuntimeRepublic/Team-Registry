#!/usr/bin/env node
'use strict';
// Checks watch duty and watch report files (watch-duty/1, watch-report/1). Plain Node, no packages.
// Usage: node check.js FILE_OR_FOLDER [...]   Folders are searched for *.json.
// It checks the form, official https links, call signs and personal data. It does not check facts:
// a second team member does that and sets "checked_by" on the report.
const fs = require('fs');
const path = require('path');

const SCOPES = {
  bill: ['congress', 'bill'],
  committee: ['chamber', 'committee'],
  member: ['chamber'],
  chamber: ['chamber'],
  department: ['department'],
  agency: ['agency'],
  legislature: ['state', 'chamber'],
  team: ['team'],
  office: ['office'],
};
const OFFICE_ID = /^[a-z]{2}-[a-z0-9]+(-[a-z0-9]+){0,4}$/; // ks-04, ks-sen-c2, us-president, ks-governor
const AI_TYPES = ['claude', 'chatgpt', 'grok', 'gemini', 'copilot', 'other'];
const AI_MODES = ['scheduled', 'manual'];
const CADENCES = ['daily', 'weekly'];
const NEWSLETTER = ['lead', 'on-board', 'committee', 'washington', 'action', 'none'];
const SIGNALS = ['progress', 'setback', 'watch', 'action'];
const STATUS = ['open', 'active', 'paused'];
const WATCHES = /^([A-Z]{2}-legislature|[A-Z]{2}-(county|city)-[a-z0-9-]+|[A-Z]{2}-usd-[0-9]{3}|[A-Z]{2}-school-[a-z0-9-]+|US-congress|US-executive|US-senate|US-house|US-dept-[a-z-]+|US-president)$/;
const CALLSIGN = /^[A-Za-z0-9]{3,20}$/;
const SLUG = /^[a-z0-9](?:[a-z0-9-]{0,78}[a-z0-9])?$/;
const DATE = /^\d{4}-\d{2}-\d{2}$/;
const PERSONAL = [
  [/[^@\s/]+@[^@\s]+\.[a-z]{2,}/i, 'an email address'],
  [/\(?\b\d{3}\)?[-. ]\d{3}[-. ]\d{4}\b/, 'a phone number'],
  [/\b\d{2,6}\s+[NSEW]?\.?\s*[A-Za-z]+\s+(st|street|ave|avenue|rd|road|dr|drive|ct|court|ln|lane|blvd)\b/i, 'a street address'],
];
const isMonday = (d) => DATE.test(d) && new Date(d + 'T00:00:00Z').getUTCDay() === 1;
const https = (u) => typeof u === 'string' && /^https:\/\/[^\s]+$/.test(u);
const by = (s) => typeof s === 'string' && /^[A-Za-z0-9]{3,20}( \(AI: [A-Za-z0-9 .-]{2,30}\))?$/.test(s);

function personal(obj) {
  const text = JSON.stringify(obj).replace(/"https:\/\/[^"]*"/g, '""');
  return PERSONAL.filter(([re]) => re.test(text)).map(([, what]) => `looks like it contains ${what}: remove personal data`);
}

function checkDuty(d) {
  const e = [];
  if (!SLUG.test(d.id || '')) e.push('id: lower case letters, numbers and dashes, for example "team-america-hr25-bill".');
  if (!SLUG.test(d.team || '')) e.push('team: the team slug.');
  if (!d.goal || String(d.goal).length > 160) e.push('goal: required, 160 characters at most.');
  if (!SCOPES[d.scope]) e.push(`scope must be one of: ${Object.keys(SCOPES).join(', ')}.`);
  else {
    const t = d.target || {};
    for (const k of SCOPES[d.scope]) if (t[k] === undefined || t[k] === '') e.push(`target.${k} is required for scope "${d.scope}".`);
    if (t.office !== undefined && !OFFICE_ID.test(String(t.office))) e.push('target.office: the Office Holder page ID, for example "ks-04", "ks-sen-c2" or "us-president".');
  }
  if (d.watches !== null && !WATCHES.test(d.watches || '')) e.push('watches: like "US-house", "US-senate", "US-congress", "US-executive", "US-dept-treasury" or "KS-legislature", or null for a team duty.');
  if (!STATUS.includes(d.status)) e.push(`status must be one of: ${STATUS.join(', ')}.`);
  if (d.status === 'open') {
    if (d.human !== null) e.push('an open duty has "human": null until an active member takes it.');
  } else if (!CALLSIGN.test(d.human || '')) e.push('human: the call sign of the member who answers for this duty.');
  if (d.backup !== null && d.backup !== undefined && !CALLSIGN.test(d.backup)) e.push('backup: a call sign, or null.');
  if (d.backup && d.backup === d.human) e.push('backup must be a different person.');
  const ai = d.ai || {};
  if (d.status !== 'open' || ai.type !== null) {
    if (!AI_TYPES.includes(ai.type)) e.push(`ai.type must be one of: ${AI_TYPES.join(', ')} (null while open).`);
    if (!AI_MODES.includes(ai.mode)) e.push(`ai.mode must be one of: ${AI_MODES.join(', ')} (null while open).`);
  }
  if (!CADENCES.includes(d.cadence)) e.push(`cadence must be one of: ${CADENCES.join(', ')}.`);
  if (!Array.isArray(d.sources) || !d.sources.length || !d.sources.every(https)) e.push('sources: 1 or more official https links.');
  if (typeof d.report_to !== 'string' || !/^[A-Za-z0-9._/-]+\/$/.test(d.report_to) || d.report_to.includes('..')) e.push('report_to: a folder in the team repo ending in "/", for example "watch/reports/".');
  if (!NEWSLETTER.includes(d.newsletter)) e.push(`newsletter must be one of: ${NEWSLETTER.join(', ')}.`);
  if (d.voted !== null && d.voted !== undefined) {
    if (!https(d.voted.issue || '') || !DATE.test(d.voted.passed || '')) e.push('voted: { "issue": vote link, "passed": "YYYY-MM-DD" }, or null until the team votes.');
  }
  return e;
}

function checkReport(r) {
  const e = [];
  if (!SLUG.test(r.duty || '')) e.push('duty: the id of the duty this report is for.');
  if (!isMonday(r.week || '')) e.push('week: the Monday of the week, YYYY-MM-DD.');
  if (!by(r.by)) e.push('by: the call sign, then the AI used, for example "Longbow (AI: Claude)".');
  if (!Array.isArray(r.items)) e.push('items must be a list (it can be empty).');
  else r.items.forEach((it, i) => {
    const w = `items[${i}]`;
    if (!DATE.test(it.date || '')) e.push(`${w}: date YYYY-MM-DD.`);
    if (!it.what || String(it.what).length > 240) e.push(`${w}: what happened, 240 characters at most.`);
    if (!https(it.source)) e.push(`${w}: source must be an official https link.`);
    if (!SIGNALS.includes(it.signal)) e.push(`${w}: signal must be one of: ${SIGNALS.join(', ')}.`);
    if (typeof it.unverified !== 'boolean') e.push(`${w}: unverified must be true or false.`);
  });
  if (!r.summary || String(r.summary).length > 200) e.push('summary: one line for the newsletter, 200 characters at most.');
  if (r.checked_by !== null && !CALLSIGN.test(r.checked_by || '')) e.push('checked_by: the call sign of the second member who checked it, or null.');
  if (r.checked_by && typeof r.by === 'string' && r.by.split(' ')[0] === r.checked_by) e.push('checked_by must be a different person from the author.');
  return e;
}

function check(obj) {
  if (!obj || typeof obj !== 'object') return ['not a JSON object'];
  let e;
  if (obj.format === 'watch-duty/1') e = checkDuty(obj);
  else if (obj.format === 'watch-report/1') e = checkReport(obj);
  else return ['format must be "watch-duty/1" or "watch-report/1"'];
  return e.concat(personal(obj));
}

function files(p) {
  const st = fs.statSync(p);
  if (st.isFile()) return [p];
  return fs.readdirSync(p).flatMap((f) => files(path.join(p, f))).filter((f) => f.endsWith('.json'));
}

if (require.main === module) {
  const args = process.argv.slice(2);
  if (!args.length) { console.log('Usage: node check.js FILE_OR_FOLDER [...]'); process.exit(2); }
  let bad = 0;
  for (const f of args.flatMap((a) => (fs.existsSync(a) ? files(a) : []))) {
    let e;
    try { e = check(JSON.parse(fs.readFileSync(f, 'utf8'))); } catch (x) { e = [`not valid JSON (${x.message})`]; }
    if (e.length) { bad++; console.log(`FAIL ${f}`); e.forEach((m) => console.log(`  - ${m}`)); } else console.log(`ok   ${f}`);
  }
  process.exit(bad ? 1 : 0);
}

module.exports = { check, checkDuty, checkReport };
