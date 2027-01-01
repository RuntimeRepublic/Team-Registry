'use strict';
// Checks every team folder on each pull request. Plain Node, no packages.
const fs = require('fs');
const path = require('path');
const { checkSeasons } = require('../seasons/plan.js');
const { checkSessions } = require('../sessions/check.js');

const SLUG = /^[a-z0-9](?:[a-z0-9-]{0,48}[a-z0-9])?$/;
const DATE = /^\d{4}-\d{2}-\d{2}$/;
const LEVELS = ['federal', 'state', 'county', 'city', 'school'];
const MAX_PARAGRAPHS = 3;
const MAX_WORDS = 250;
const LOGIN = /^[a-z0-9](?:[a-z0-9-]{0,38})$/;
const CALLSIGN = /^[A-Za-z0-9]{3,20}$/;
// Control documents a team can work toward (AGCL 14, NBBF 14, NBEF root), or "all".
const CONTROL = /^(all|AGCL-(000|00[A-M])|NBBF-(0[0-9]|1[0-3])|NBEF-00)$/;

function storyProblems(text) {
  const paras = text.trim().split(/\n\s*\n/).filter((p) => p.trim());
  const words = text.trim().split(/\s+/).filter(Boolean).length;
  const out = [];
  if (!paras.length) out.push('Our Story is empty.');
  if (paras.length > MAX_PARAGRAPHS) out.push(`Our Story has ${paras.length} paragraphs; the limit is ${MAX_PARAGRAPHS}.`);
  if (words > MAX_WORDS) out.push(`Our Story has ${words} words; the limit is about ${MAX_WORDS}.`);
  return out;
}

function teamProblems(t, slug) {
  const out = [];
  if (t.slug !== slug) out.push(`team.json slug "${t.slug}" must match the folder name "${slug}".`);
  if (!SLUG.test(t.slug || '')) out.push('slug: lower case letters, numbers and dashes only.');
  if (!t.name || t.name.length > 80) out.push('name: required, 80 characters at most.');
  if (!LEVELS.includes(t.level)) out.push(`level must be one of: ${LEVELS.join(', ')}.`);
  if (!/^[A-Za-z0-9-]+\/[A-Za-z0-9._-]+$/.test(t.repo || '')) out.push('repo must look like Owner/Repo.');
  if (!Array.isArray(t.topics) || !t.topics.length || t.topics.some((x) => !/^[a-z0-9-]{1,40}$/.test(x))) out.push('topics: 1 or more short lower-case tags with dashes.');
  if (t.deadline && !DATE.test(t.deadline)) out.push('deadline must be YYYY-MM-DD.');
  if (t.status && !['on-track', 'needs-help', 'paused'].includes(t.status)) out.push('status must be "on-track", "needs-help" or "paused" (shown in the Teams menu).');
  if (t.roster && !['login', 'callsign'].includes(t.roster)) out.push('roster must be "login" (files named by GitHub username) or "callsign" (files named by call sign).');
  const stages = (v) => Array.isArray(v) && v.every((n) => Number.isInteger(n) && n >= 1 && n <= 5);
  if (t.controls !== undefined && (!Array.isArray(t.controls) || !t.controls.length || t.controls.some((c) => !CONTROL.test(c)))) out.push('controls: a list like ["all"] or ["AGCL-00C", "NBBF-05"] (AGCL-000, AGCL-00A to AGCL-00M, NBBF-00 to NBBF-13, NBEF-00).');
  if (t.record !== undefined && !stages(t.record)) out.push('record: the Runtime stages the team has worked on, numbers 1 to 5 (1 Tax once, 2 Spend once, 3 Answer every 4 months, 4 Clawback, 5 See it all).');
  if (t.bills !== undefined && (!Array.isArray(t.bills) || t.bills.some((b) => !b || !b.id || String(b.id).length > 40 || (b.stages !== undefined && !stages(b.stages))))) out.push('bills: a list like [{ "id": "H.R. 25", "stages": [1] }]; id up to 40 characters, stages 1 to 5.');
  if (t.seats !== undefined && !(Number.isInteger(t.seats) && t.seats >= 1 && t.seats <= 50)) out.push('seats: the team\'s seat limit, a whole number from 1 to 50.');
  if (t.watches !== undefined && (!Array.isArray(t.watches) || t.watches.some((w) => !/^([A-Z]{2}-legislature|[A-Z]{2}-(county|city)-[a-z0-9-]+|[A-Z]{2}-usd-[0-9]{3}|[A-Z]{2}-school-[a-z0-9-]+|US-congress|US-executive|US-senate|US-house|US-dept-[a-z]+)$/.test(w)))) out.push('watches: a list like ["KS-legislature"], or for a national team "US-congress", "US-executive" (all 15 departments), "US-senate", "US-house" or "US-dept-treasury", or a local body such as "KS-county-sedgwick", "KS-city-wichita" "KS-usd-266" or "CA-school-riverside-unified". It turns that capital\'s star gold on the map while the team is active.');
  if (t.not_covered !== undefined && (typeof t.not_covered !== 'string' || t.not_covered.length > 160)) out.push('not_covered: one honest line, 160 characters at most, on what the team\'s work doesn\'t fix.');
  return out;
}

function calendarProblems(c) {
  const out = [];
  if (!c || !Array.isArray(c.events)) return ['calendar.json needs an "events" list.'];
  c.events.forEach((e, i) => {
    if (!DATE.test(e.date || '')) out.push(`calendar event ${i + 1}: date must be YYYY-MM-DD.`);
    if (!e.title || e.title.length > 90) out.push(`calendar event ${i + 1}: title required, 90 characters at most.`);
    if (e.link && !/^https:\/\//.test(e.link)) out.push(`calendar event ${i + 1}: link must start with https://`);
  });
  return out;
}

function stateProblems(s) {
  const out = [];
  if (!s || !Array.isArray(s.measures)) return ['state.json needs a "measures" list.'];
  if (s.measures.length < 1 || s.measures.length > 6) out.push('state.json: 1 to 6 measures.');
  s.measures.forEach((m, i) => {
    if (!m.name) out.push(`measure ${i + 1}: name required.`);
    if (m.now !== null && typeof m.now !== 'number') out.push(`measure ${i + 1}: now must be a number, or null if not checked yet.`);
    if (typeof m.target !== 'number') out.push(`measure ${i + 1}: target must be a number.`);
    if (m.by && !DATE.test(m.by)) out.push(`measure ${i + 1}: by must be YYYY-MM-DD.`);
  });
  return out;
}

const POST_FILE = /^\d{4}-\d{2}-\d{2}-[a-z0-9-]{3,60}\.md$/;
const POST_TYPES = ['finding', 'weekly-report', 'action', 'win', 'correction'];
const RATINGS = ['toward', 'no-change', 'away'];
const MAX_POST_WORDS = 400;

// Reads the simple header between --- lines: "key: value" and "- item" lists.
function parsePost(text) {
  const m = text.match(/^---\r?\n([\s\S]*?)\r?\n---\r?\n?([\s\S]*)$/);
  if (!m) return null;
  const head = {};
  let list = null;
  for (const line of m[1].split(/\r?\n/)) {
    const kv = line.match(/^([a-z]+):\s*(.*)$/);
    const li = line.match(/^\s*-\s+(.+)$/);
    if (kv) { list = null; head[kv[1]] = kv[2].trim(); if (!kv[2].trim()) { head[kv[1]] = []; list = kv[1]; } }
    else if (li && list) head[list].push(li[1].trim());
  }
  return { head, body: m[2] };
}

function postProblems(text, file) {
  const out = [];
  if (!POST_FILE.test(file)) out.push('file name must be YYYY-MM-DD-short-title.md (lower case, dashes).');
  const p = parsePost(text);
  if (!p) return out.concat('needs a header between --- lines (copy POST-TEMPLATE.md).');
  const h = p.head;
  if (!h.title || typeof h.title !== 'string' || h.title.length > 100) out.push('title: required, 100 characters at most.');
  if (!POST_TYPES.includes(h.type)) out.push(`type must be one of: ${POST_TYPES.join(', ')}.`);
  if (!RATINGS.includes(h.rating)) out.push('rating is required: toward, no-change or away. No rating, no post.');
  if (!h.control || typeof h.control !== 'string' || !/AGCL|NBBF|NBEF|rule/i.test(h.control)) out.push('control: name the control the rating is measured against (for example "AGCL Point 07" or "NBBF CONTROL 11").');
  const src = Array.isArray(h.sources) ? h.sources : [];
  if (!src.length) out.push('sources: at least one official source link.');
  src.forEach((u, i) => { if (!/^https:\/\/\S+$/.test(u)) out.push(`source ${i + 1} must be a full https:// link.`); });
  if (!CALLSIGN.test(h.author || '')) out.push('author: your call sign (3 to 20 letters or numbers).');
  if (h.type === 'correction' && !POST_FILE.test(h.corrects || '')) out.push('a correction needs "corrects:" with the file name of the post it fixes.');
  const words = p.body.trim().split(/\s+/).filter(Boolean).length;
  if (!words) out.push('the post has no text under the header.');
  if (words > MAX_POST_WORDS) out.push(`the post has ${words} words; keep it to ${MAX_POST_WORDS} (one issue per post).`);
  if (/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/.test(text)) out.push('remove email addresses (call signs only).');
  return out;
}

function memberProblems(m, file) {
  const out = [];
  const login = file.replace(/\.json$/, '');
  if (!m || m.format !== 'member/1') out.push('format must be "member/1".');
  if (!m) return out;
  if (!LOGIN.test(m.login || '')) out.push('login: your GitHub username in lower case.');
  if (m.login !== login) out.push(`login "${m.login}" must match the file name "${login}.json".`);
  if (!CALLSIGN.test(m.callsign || '')) out.push('callsign: 3 to 20 letters and digits, no spaces.');
  if (m.approved && !DATE.test(m.approved)) out.push('approved must be YYYY-MM-DD (or blank until a team admin approves).');
  return out;
}

function readJson(file, problems, label) {
  try { return JSON.parse(fs.readFileSync(file, 'utf8')); } catch (e) { problems.push(`${label}: not valid JSON (${e.message}). Check commas and quotes.`); return null; }
}

function checkAll(root) {
  const problems = [];
  const dir = path.join(root, 'teams');
  for (const slug of fs.readdirSync(dir)) {
    const p = path.join(dir, slug);
    if (!fs.statSync(p).isDirectory()) continue;
    const tag = (m) => problems.push(`teams/${slug}: ${m}`);
    const team = fs.existsSync(path.join(p, 'team.json')) ? readJson(path.join(p, 'team.json'), problems, `teams/${slug}/team.json`) : (tag('team.json is missing.'), null);
    if (team) teamProblems(team, slug).forEach(tag);
    if (fs.existsSync(path.join(p, 'story.md'))) storyProblems(fs.readFileSync(path.join(p, 'story.md'), 'utf8')).forEach(tag);
    if (fs.existsSync(path.join(p, 'calendar.json'))) { const c = readJson(path.join(p, 'calendar.json'), problems, `teams/${slug}/calendar.json`); if (c) calendarProblems(c).forEach(tag); }
    if (fs.existsSync(path.join(p, 'state.json'))) { const s = readJson(path.join(p, 'state.json'), problems, `teams/${slug}/state.json`); if (s) stateProblems(s).forEach(tag); }
    const pdir = path.join(p, 'posts');
    if (fs.existsSync(pdir)) {
      for (const f of fs.readdirSync(pdir).filter((x) => x.endsWith('.md') && x !== 'README.md').sort()) {
        postProblems(fs.readFileSync(path.join(pdir, f), 'utf8'), f).forEach((x) => problems.push(`teams/${slug}/posts/${f}: ${x}`));
      }
    }
  }
  const mdir = path.join(root, 'members');
  if (fs.existsSync(mdir)) {
    const seen = {};
    for (const f of fs.readdirSync(mdir).filter((x) => x.endsWith('.json')).sort()) {
      const m = readJson(path.join(mdir, f), problems, `members/${f}`);
      memberProblems(m, f).forEach((x) => problems.push(`members/${f}: ${x}`));
      const k = m && typeof m.callsign === 'string' ? m.callsign.toLowerCase() : null;
      if (k && seen[k]) problems.push(`members/${f}: call sign "${m.callsign}" is already used by members/${seen[k]} (capitals don't count).`);
      else if (k) seen[k] = f;
    }
  }
  return problems.concat(checkSeasons(root), checkSessions(root));
}

module.exports = { parsePost, postProblems, memberProblems, storyProblems, teamProblems, calendarProblems, stateProblems, checkAll };

if (require.main === module) {
  const problems = checkAll(process.argv[2] || '.');
  if (problems.length) { console.log(problems.map((p) => '- ' + p).join('\n')); process.exit(1); }
  console.log('All team files look good.');
}
