// Makes a new county team: creates RuntimeRepublic/Team-<ST>-<County> from templates/team-repo,
// and writes teams/<slug>/ in this repo (the workflow opens the pull request).
// Env: ST, COUNTY, ADMIN, VISIBILITY, TEAM_REPO_TOKEN (fine-grained token: Administration + Contents, write).
// node .github/new-team/make.js --selftest   (offline check, creates nothing)
const fs = require('fs'), path = require('path');
const ORG = 'RuntimeRepublic';
const STATES = {AL:'Alabama',AK:'Alaska',AZ:'Arizona',AR:'Arkansas',CA:'California',CO:'Colorado',CT:'Connecticut',DE:'Delaware',DC:'District of Columbia',FL:'Florida',GA:'Georgia',HI:'Hawaii',ID:'Idaho',IL:'Illinois',IN:'Indiana',IA:'Iowa',KS:'Kansas',KY:'Kentucky',LA:'Louisiana',ME:'Maine',MD:'Maryland',MA:'Massachusetts',MI:'Michigan',MN:'Minnesota',MS:'Mississippi',MO:'Missouri',MT:'Montana',NE:'Nebraska',NV:'Nevada',NH:'New Hampshire',NJ:'New Jersey',NM:'New Mexico',NY:'New York',NC:'North Carolina',ND:'North Dakota',OH:'Ohio',OK:'Oklahoma',OR:'Oregon',PA:'Pennsylvania',RI:'Rhode Island',SC:'South Carolina',SD:'South Dakota',TN:'Tennessee',TX:'Texas',UT:'Utah',VT:'Vermont',VA:'Virginia',WA:'Washington',WV:'West Virginia',WI:'Wisconsin',WY:'Wyoming'};

function plan({ st, county, admin, date }) {
  st = String(st || '').trim().toUpperCase();
  county = String(county || '').trim().replace(/\s+(county|parish)$/i, '').replace(/\s+/g, ' ');
  if (!STATES[st]) throw new Error('State must be a 2-letter code, like CA.');
  if (!/^[A-Za-z][A-Za-z .'-]{1,40}$/.test(county)) throw new Error('County name: letters, spaces, periods, apostrophes and dashes only.');
  if (!/^[A-Za-z][A-Za-z0-9_-]{1,30}$/.test(admin || '')) throw new Error('Admin must be a call sign, like Longbow.');
  const title = county.replace(/\b\w/g, (c) => c.toUpperCase());
  const unit = st === 'LA' ? 'Parish' : 'County';
  const dash = title.replace(/[ .']+/g, '-').replace(/-+/g, '-');
  const v = {
    ST: st, STATE_NAME: STATES[st], NAME: `Team ${title} ${unit}`, PLACE: `${title} ${unit}, ${STATES[st]}`,
    SLUG: `team-${dash.toLowerCase()}-${unit.toLowerCase()}`, REPO: `Team-${st}-${dash}-${unit}`,
    COUNTY_Q: encodeURIComponent(title.toLowerCase()), ADMIN: admin, DATE: date,
    GOAL: `Map every government that taxes a spot in ${title} ${unit} and get the county report to Level 2, Verified, in the County Map Standard.`,
  };
  const d = new Date(date + 'T12:00:00Z'); d.setUTCMonth(d.getUTCMonth() + 3);
  v.DEADLINE = d.toISOString().slice(0, 10);
  return v;
}

function fill(text, v) { return text.replace(/\{\{([A-Z_]+)\}\}/g, (m, k) => (k in v ? v[k] : m)); }

function repoFiles(root, v) {
  const base = path.join(root, 'templates', 'team-repo'), out = {};
  const walk = (dir) => fs.readdirSync(dir, { withFileTypes: true }).forEach((e) => {
    const p = path.join(dir, e.name);
    if (e.isDirectory()) return walk(p);
    let rel = path.relative(base, p).split(path.sep).join('/');
    if (rel === 'members/ADMIN.md') rel = `members/${v.ADMIN}.md`;
    out[rel] = fill(fs.readFileSync(p, 'utf8'), v);
  });
  walk(base);
  return out;
}

function teamFiles(v) {
  const team = { format: 'team-file/2', slug: v.SLUG, name: v.NAME, level: 'county', place: v.PLACE,
    topics: ['property-tax', v.STATE_NAME.toLowerCase().replace(/ /g, '-'), v.SLUG.replace(/^team-/, '')],
    goal: v.GOAL, deadline: v.DEADLINE, repo: `${ORG}/${v.REPO}`, members_path: 'members', roster: 'callsign',
    activity_path: 'data/activity.json', approved: '', controls: ['all'], record: [] };
  return {
    'team.json': JSON.stringify(team, null, 2) + '\n',
    'calendar.json': '{ "events": [] }\n',
    'state.json': JSON.stringify({ measures: [
      { name: 'Seats filled', now: 0, target: 13, by: v.DEADLINE },
      { name: 'County Map Standard level reached', now: 0, target: 2, by: v.DEADLINE } ] }, null, 2) + '\n',
    'story.md': `${v.NAME} started ${v.DATE}. (Draft for the team to write: why this county, and what the team will do first.)\n`,
  };
}

async function gh(token, method, url, body) {
  const r = await fetch('https://api.github.com' + url, { method, headers: { Authorization: `Bearer ${token}`, Accept: 'application/vnd.github+json', 'User-Agent': 'team-registry-new-team' }, body: body ? JSON.stringify(body) : undefined });
  const t = await r.text();
  if (!r.ok) throw new Error(`${method} ${url}: ${r.status} ${t.slice(0, 300)}`);
  return t ? JSON.parse(t) : {};
}

async function main() {
  const root = path.resolve(__dirname, '..', '..');
  if (process.argv.includes('--selftest')) {
    const v = plan({ st: 'ca', county: 'Riverside County', admin: 'Longbow', date: '2026-12-30' });
    const ok = v.REPO === 'Team-CA-Riverside-County' && v.SLUG === 'team-riverside-county' && v.PLACE === 'Riverside County, California' && v.DEADLINE === '2027-03-30';
    const p2 = plan({ st: 'KS', county: 'mcpherson', admin: 'Longbow', date: '2026-12-30' });
    const f = repoFiles(root, v);
    const ok2 = p2.REPO === 'Team-KS-Mcpherson-County' && f['members/Longbow.md'] && !/\{\{/.test(Object.values(f).join(''));
    let bad = false; try { plan({ st: 'XX', county: 'a', admin: 'L' }); } catch (e) { bad = true; }
    if (!(ok && ok2 && bad)) { console.error('selftest FAILED', v, p2, Object.keys(f)); process.exit(1); }
    return console.log('selftest ok:', Object.keys(f).join(', '));
  }
  const token = process.env.TEAM_REPO_TOKEN;
  if (!token) throw new Error('Missing the TEAM_REPO_TOKEN secret. See .github/new-team/README.md.');
  const v = plan({ st: process.env.ST, county: process.env.COUNTY, admin: process.env.ADMIN, date: new Date().toISOString().slice(0, 10) });
  const dir = path.join(root, 'teams', v.SLUG);
  if (fs.existsSync(dir)) throw new Error(`teams/${v.SLUG} already exists.`);
  let exists = true;
  try { await gh(token, 'GET', `/repos/${ORG}/${v.REPO}`); } catch (e) { exists = false; }
  if (!exists) {
    await gh(token, 'POST', `/orgs/${ORG}/repos`, { name: v.REPO, description: `Runtime Republic county team: ${v.PLACE}`, private: process.env.VISIBILITY !== 'public', auto_init: false, has_wiki: false });
    for (const [rel, text] of Object.entries(repoFiles(root, v))) {
      await gh(token, 'PUT', `/repos/${ORG}/${v.REPO}/contents/${rel}`, { message: `[${v.REPO}] - Added - ${rel}`, content: Buffer.from(text).toString('base64') });
    }
    console.log(`Created ${ORG}/${v.REPO}`);
  } else console.log(`${ORG}/${v.REPO} already exists; registering it.`);
  fs.mkdirSync(path.join(dir, 'posts'), { recursive: true });
  for (const [f, t] of Object.entries(teamFiles(v))) fs.writeFileSync(path.join(dir, f), t);
  fs.copyFileSync(path.join(root, 'teams', 'team-sheridan-county', 'posts', 'README.md'), path.join(dir, 'posts', 'README.md'));
  fs.appendFileSync(process.env.GITHUB_OUTPUT || '/dev/null', `slug=${v.SLUG}\nrepo=${v.REPO}\nname=${v.NAME}\n`);
}
main().catch((e) => { console.error(e.message); process.exit(1); });
