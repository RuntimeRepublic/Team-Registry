'use strict';
// Checks session/1 files in sessions/ (legislative sessions and executive terms). Plain Node, no packages.
// It checks form, dates and official https links. It does not check facts: researchers and a second member do.
const fs = require('fs');
const path = require('path');

const DATE = /^\d{4}-\d{2}-\d{2}$/;
const SLUG = /^[a-z0-9](?:[a-z0-9-]{0,78}[a-z0-9])?$/;
const KINDS = ['legislature', 'executive'];
const CHAMBERS = ['house', 'senate', 'both', 'committee', 'executive'];
const CONTROL_LEVELS = ['constitution', 'rules', 'joint-rules', 'statute', 'order'];
const OFFICIAL = /^https:\/\/([a-z0-9-]+\.)*(gov|house\.gov|senate\.gov|congress\.gov|ks\.gov|kslegislature\.gov|kansas\.gov|archives\.gov|govinfo\.gov|whitehouse\.gov|federalregister\.gov|github\.com)(\/[^\s]*)?$/;
const official = (u) => typeof u === 'string' && OFFICIAL.test(u);

function checkSession(s) {
  const e = [];
  if (s.format !== 'session/1') e.push('format must be "session/1".');
  if (!SLUG.test(s.id || '')) e.push('id: lower case with dashes, for example "us-congress-120".');
  if (!s.name) e.push('name is required.');
  if (!KINDS.includes(s.kind)) e.push(`kind must be one of: ${KINDS.join(', ')}.`);
  if (!DATE.test(s.from || '') || !DATE.test(s.to || '') || s.from > s.to) e.push('from and to: YYYY-MM-DD, from before to.');
  if (!DATE.test(s.checked || '')) e.push('checked: the date someone last checked this file against official sources.');
  if (!Array.isArray(s.sources) || !s.sources.length || !s.sources.every(official)) e.push('sources: official https links only (.gov sites).');
  for (const [i, ev] of (s.calendar || []).entries()) {
    if (!DATE.test(ev.date || '')) e.push(`calendar ${i + 1}: date YYYY-MM-DD.`);
    if (!ev.what) e.push(`calendar ${i + 1}: what is required.`);
    if (!CHAMBERS.includes(ev.chamber)) e.push(`calendar ${i + 1}: chamber must be one of: ${CHAMBERS.join(', ')}.`);
    if (typeof ev.verified !== 'boolean') e.push(`calendar ${i + 1}: verified must be true or false.`);
    if (ev.verified && !official(ev.source)) e.push(`calendar ${i + 1}: a verified date needs an official source link.`);
  }
  for (const [i, c] of (s.controls || []).entries()) {
    if (!c.name || !CONTROL_LEVELS.includes(c.level)) e.push(`control ${i + 1}: name and level (${CONTROL_LEVELS.join(', ')}).`);
    if (c.link && !official(c.link)) e.push(`control ${i + 1}: link must be an official https link.`);
  }
  for (const [i, c] of (s.committees || []).entries()) {
    if (!c.name || !['house', 'senate', 'joint'].includes(c.chamber)) e.push(`committee ${i + 1}: name and chamber (house, senate, joint).`);
    if (c.members && !Array.isArray(c.members)) e.push(`committee ${i + 1}: members is a list.`);
  }
  for (const [i, o] of (s.offices || []).entries()) {
    if (!o.id || !o.title) e.push(`office ${i + 1}: id and title are required.`);
  }
  if (s.researched_by !== null && s.researched_by !== undefined && !/^[A-Za-z0-9]{3,20}$/.test(s.researched_by)) e.push('researched_by: a call sign, or null.');
  return e;
}

function checkSessions(root) {
  const dir = path.join(root, 'sessions');
  if (!fs.existsSync(dir)) return [];
  const out = [];
  for (const f of fs.readdirSync(dir).filter((x) => x.endsWith('.json')).sort()) {
    let s;
    try { s = JSON.parse(fs.readFileSync(path.join(dir, f), 'utf8')); } catch (err) { out.push(`sessions/${f}: not valid JSON (${err.message}).`); continue; }
    if (s.id && f !== s.id + '.json') out.push(`sessions/${f}: the file name must be the id plus .json.`);
    for (const p of checkSession(s)) out.push(`sessions/${f}: ${p}`);
  }
  return out;
}

module.exports = { checkSession, checkSessions };
