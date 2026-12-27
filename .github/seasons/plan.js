'use strict';
// Turns season files and each team's own weeks into a week-by-week plan, one small file per team: data/week-plan/<slug>.json.
// Order: the team's own week, then its season (the busiest one if it follows several), then the base (1 action a week).
const fs = require('fs');
const path = require('path');

const OUT_DIR = 'data/week-plan';
const WEEKS_AHEAD = 13;
const MAX_REST = 3; // a team can set at most this many rest weeks in a row while its season is busy
const PACES = ['weekly', 'monthly', 'rest'];
const DATE = /^\d{4}-\d{2}-\d{2}$/;
const SLUG = /^[a-z0-9](?:[a-z0-9-]{0,48}[a-z0-9])?$/;
const CALLSIGN = /^[A-Za-z0-9]{3,20}$/;

const add = (ymd, n) => new Date(Date.parse(ymd + 'T00:00:00Z') + n * 86400000).toISOString().slice(0, 10);
const monday = (ymd) => add(ymd, -((new Date(ymd + 'T00:00:00Z').getUTCDay() + 6) % 7));
const realDate = (d) => DATE.test(d || '') && !Number.isNaN(Date.parse(d + 'T00:00:00Z')) && add(d, 0) === d;

// The season a week belongs to is the one its Wednesday falls in.
const seasonAt = (file, week) => (file.seasons || []).find((s) => s.from <= add(week, 2) && s.to >= add(week, 2)) || null;

// An unconfirmed season slows to the monthly pace from its recheck date on, so a wrong guess never costs anyone.
function seasonWeek(file, week) {
  const s = seasonAt(file, week);
  if (!s) return { season: `${file.name}: no season on file`, pace: 'monthly', counts: [], note: 'No dates on file for this week, so the quieter pace applies.' };
  const slow = s.verified === false && s.recheck && week >= s.recheck && s.pace === 'weekly';
  return { season: `${file.name}: ${s.name}`, pace: slow ? 'monthly' : s.pace, counts: s.counts, note: s.note + (slow ? ' These dates have not been confirmed, so the quieter pace applies.' : '') };
}

const minimumFor = (pace, week) => (pace === 'weekly' ? 1 : pace === 'monthly' && Number(week.slice(8)) <= 7 ? 1 : 0);

function planWeek({ week, seasons, own, always, all }) {
  const parts = seasons.map((f) => seasonWeek(f, week));
  const base = !parts.length;
  let minimum = base ? 1 : Math.max(...parts.map((p) => minimumFor(p.pace, week)));
  let counts = base ? all : [...new Set([...parts.flatMap((p) => p.counts), ...always])];
  let note = parts.map((p) => p.note).filter(Boolean).join(' ');
  if (own) {
    if (Number.isInteger(own.minimum)) minimum = own.minimum;
    if (Array.isArray(own.counts) && own.counts.length) counts = [...new Set([...own.counts, ...always])];
    if (own.note) note = own.note;
  }
  return { week, ends: add(week, 6), season: base ? 'Base rule' : parts.map((p) => p.season).join(' + '), minimum, rest: minimum === 0, counts, note, set_by: own ? own.set_by : null };
}

const readJson = (f) => JSON.parse(fs.readFileSync(f, 'utf8'));

function load(root) {
  const dir = path.join(root, 'seasons');
  const catalog = readJson(path.join(dir, 'activities.json')).activities;
  const seasons = {};
  for (const f of fs.readdirSync(dir).filter((x) => x.endsWith('.json') && x !== 'activities.json').sort()) { const s = readJson(path.join(dir, f)); seasons[s.id] = s; }
  return { catalog, seasons };
}

function teamPlan(root, slug, { catalog, seasons }, from, n) {
  const p = path.join(root, 'teams', slug);
  const team = readJson(path.join(p, 'team.json'));
  const own = fs.existsSync(path.join(p, 'weeks.json')) ? readJson(path.join(p, 'weeks.json')).weeks : [];
  const files = (team.seasons || []).map((id) => seasons[id]).filter(Boolean);
  const always = catalog.filter((a) => a.always).map((a) => a.id);
  const weeks = [];
  for (let i = 0; i < n; i++) { const week = add(from, 7 * i); weeks.push(planWeek({ week, seasons: files, own: own.find((w) => w.week === week), always, all: catalog.map((a) => a.id) })); }
  return { slug, name: team.name, repo: team.repo, follows: team.seasons || [], weeks };
}

function build({ root, today }) {
  const data = load(root);
  const slugs = fs.readdirSync(path.join(root, 'teams')).filter((s) => fs.existsSync(path.join(root, 'teams', s, 'team.json'))).sort();
  const head = {
    format: 'week-plan/1', updated: today, this_week: monday(today),
    how: 'Weeks run Monday to Sunday, Central time. minimum = actions needed that week; 0 = a rest week. Work in a rest week still counts, and covers the next week that needs an action. Log work with prompts/my-week.md. Built automatically; do not edit by hand.'
  };
  return slugs.map((s) => ({ ...head, ...teamPlan(root, s, data, monday(today), WEEKS_AHEAD), activities: data.catalog }));
}

/* ---------- Checks ---------- */

function activityProblems(c) {
  const out = []; const seen = new Set();
  if (!c || c.format !== 'activities/1' || !Array.isArray(c.activities)) return ['needs "format": "activities/1" and an "activities" list.'];
  c.activities.forEach((a, i) => {
    if (!SLUG.test(a.id || '') || seen.has(a.id)) out.push(`activity ${i + 1}: id must be short, lower case with dashes, and used once.`);
    seen.add(a.id);
    if (!a.name || !a.done) out.push(`activity ${a.id || i + 1}: needs a name and "done" (how anyone can tell it was finished).`);
  });
  if (!c.activities.some((a) => a.always)) out.push('at least one activity must be "always".');
  return out;
}

function seasonProblems(s, file, ids) {
  const out = [];
  if (!s || s.format !== 'season/1') return ['needs "format": "season/1".'];
  if (`${s.id}.json` !== file) out.push(`id "${s.id}" must match the file name.`);
  if (!s.name) out.push('name is required.');
  if (!realDate(s.checked)) out.push('checked must be the date you checked the sources (YYYY-MM-DD).');
  if (!Array.isArray(s.sources) || !s.sources.length || s.sources.some((u) => !/^https:\/\/\S+$/.test(u))) out.push('sources: at least one full https:// link to an official page.');
  if (!Array.isArray(s.seasons) || !s.seasons.length) return out.concat('seasons: at least one.');
  let last = null;
  for (const x of s.seasons) {
    const t = `season "${x.id || '?'}"`;
    if (!SLUG.test(x.id || '') || !x.name) out.push(`${t}: needs an id and a name.`);
    if (!realDate(x.from) || !realDate(x.to) || x.from > x.to) { out.push(`${t}: from and to must be real dates, in order.`); continue; }
    if (last && x.from !== add(last, 1)) out.push(`${t}: must start the day after the season before it ends (${add(last, 1)}). No gaps or overlaps.`);
    last = x.to;
    if (!PACES.includes(x.pace)) out.push(`${t}: pace must be ${PACES.join(', ')}.`);
    if (typeof x.verified !== 'boolean') out.push(`${t}: verified must be true or false.`);
    if (x.verified === false && x.pace === 'weekly' && !realDate(x.recheck)) out.push(`${t}: unconfirmed dates need a "recheck" date.`);
    if (!Array.isArray(x.counts)) out.push(`${t}: counts must be a list.`);
    else x.counts.filter((c) => !ids.has(c)).forEach((c) => out.push(`${t}: "${c}" is not in activities.json.`));
  }
  return out;
}

function weeksProblems(w, ids, teamWeek) {
  const out = []; const seen = new Set();
  if (!w || w.format !== 'weeks/1' || !Array.isArray(w.weeks)) return ['weeks.json needs "format": "weeks/1" and a "weeks" list.'];
  w.weeks.forEach((x, i) => {
    const t = `week ${x.week || i + 1}`;
    if (!realDate(x.week) || monday(x.week) !== x.week) out.push(`${t}: must be the date of a Monday.`);
    if (seen.has(x.week)) out.push(`${t}: listed twice.`);
    seen.add(x.week);
    if (!Number.isInteger(x.minimum) || x.minimum < 0 || x.minimum > 5) out.push(`${t}: minimum must be a whole number from 0 (rest) to 5.`);
    if (x.counts !== undefined && !Array.isArray(x.counts)) out.push(`${t}: counts must be a list.`);
    else (x.counts || []).filter((c) => !ids.has(c)).forEach((c) => out.push(`${t}: "${c}" is not in seasons/activities.json.`));
    if (!CALLSIGN.test(x.set_by || '')) out.push(`${t}: set_by must be a call sign.`);
    if (x.note && x.note.length > 300) out.push(`${t}: note is over 300 characters.`);
  });
  // Rest weeks in a row while the season is busy.
  const rests = w.weeks.filter((x) => x.minimum === 0 && realDate(x.week) && teamWeek(x.week)).map((x) => x.week).sort();
  for (let i = 0, run = 1; i < rests.length; i++) {
    run = i && rests[i] === add(rests[i - 1], 7) ? run + 1 : 1;
    if (run === MAX_REST + 1) out.push(`week ${rests[i]}: more than ${MAX_REST} rest weeks in a row in a busy season. The minimum is 1 action every ${MAX_REST + 1} weeks.`);
  }
  return out;
}

function checkSeasons(root) {
  const problems = [];
  const dir = path.join(root, 'seasons');
  if (!fs.existsSync(dir)) return problems;
  const safe = (f, label) => { try { return readJson(f); } catch (e) { problems.push(`${label}: not valid JSON (${e.message}). Check commas and quotes.`); return null; } };
  const c = safe(path.join(dir, 'activities.json'), 'seasons/activities.json');
  if (!c) return problems;
  activityProblems(c).forEach((m) => problems.push(`seasons/activities.json: ${m}`));
  const ids = new Set((c.activities || []).map((a) => a.id));
  const files = {};
  for (const f of fs.readdirSync(dir).filter((x) => x.endsWith('.json') && x !== 'activities.json').sort()) {
    const s = safe(path.join(dir, f), `seasons/${f}`);
    if (!s) continue;
    seasonProblems(s, f, ids).forEach((m) => problems.push(`seasons/${f}: ${m}`));
    files[s.id] = s;
  }
  for (const slug of fs.readdirSync(path.join(root, 'teams'))) {
    const p = path.join(root, 'teams', slug);
    if (!fs.existsSync(path.join(p, 'team.json'))) continue;
    let team; try { team = readJson(path.join(p, 'team.json')); } catch (e) { continue; } // reported by the team check
    const follows = Array.isArray(team.seasons) ? team.seasons : [];
    if (team.seasons !== undefined && !Array.isArray(team.seasons)) problems.push(`teams/${slug}: seasons must be a list.`);
    follows.filter((id) => !files[id]).forEach((id) => problems.push(`teams/${slug}: season "${id}" has no file in seasons/.`));
    if (!fs.existsSync(path.join(p, 'weeks.json'))) continue;
    const w = safe(path.join(p, 'weeks.json'), `teams/${slug}/weeks.json`);
    const busy = (week) => !follows.length || follows.some((id) => files[id] && seasonWeek(files[id], week).pace === 'weekly');
    if (w) weeksProblems(w, ids, busy).forEach((m) => problems.push(`teams/${slug}: ${m}`));
  }
  return problems;
}

// One line per week and per activity: short enough for any AI to read, easy to compare on GitHub.
function text(plan) {
  const { weeks, activities, ...head } = plan;
  const list = (a) => '[\n' + a.map((x) => '  ' + JSON.stringify(x)).join(',\n') + '\n ]';
  return JSON.stringify(head, null, 1).replace(/\n\}$/, '') + `,\n "weeks": ${list(weeks)},\n "activities": ${list(activities)}\n}\n`;
}

module.exports = { OUT_DIR, text, WEEKS_AHEAD, MAX_REST, add, monday, seasonAt, seasonWeek, minimumFor, planWeek, build, activityProblems, seasonProblems, weeksProblems, checkSeasons };

// node .github/seasons/plan.js [today] : write data/week-plan/ from the files here.
if (require.main === module) {
  const today = process.argv[2] || new Intl.DateTimeFormat('en-CA', { timeZone: 'America/Chicago' }).format(new Date());
  const root = path.join(__dirname, '..', '..');
  fs.mkdirSync(path.join(root, OUT_DIR), { recursive: true });
  for (const p of build({ root, today })) fs.writeFileSync(path.join(root, OUT_DIR, p.slug + '.json'), text(p));
  console.log('Wrote ' + OUT_DIR);
}
