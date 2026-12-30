// Downloads a county's public parcel (lot) lines and writes tiles for the website map.
// Kept per lot: parcel number (PIN), acres, class, appraised and assessed value, specials and
// solid waste fee (public tax roll). Never owner names, mailing or property addresses, or legal text.
//   data/lots/<id>/index.json      tile grid and source
//   data/lots/<id>/t/<i>_<j>.json  parcels whose center falls in that tile
// Runs in GitHub Actions. Usage: node build.mjs [--check]
import fs from 'fs';
import { projection, rewind } from '../districts/encode.mjs';

const cfg = JSON.parse(fs.readFileSync(new URL('./counties.json', import.meta.url)));
const BANNED = /owner|addr|_city|_zip|_stat|legal|prop_|madd|name/i;
for (const c of cfg.counties) for (const f of Object.values(c.fields)) if (BANNED.test(f)) throw new Error(`${c.id}: field "${f}" looks personal; not allowed`);
const num = (v, d = 0) => { const n = Number(v); return isFinite(n) ? Math.round(n * 10 ** d) / 10 ** d : null; };
const check = process.argv.includes('--check');
const G = cfg.grid;
const r4 = (v) => Math.round(v * 10000) / 10000;

async function getJson(url) {
  let why = '';
  for (let i = 0; i < 4; i++) {
    try {
      const r = await fetch(url, { headers: { 'User-Agent': 'RuntimeRepublic-Team-Registry' }, signal: AbortSignal.timeout(60000) });
      if (r.ok) return await r.json();
      why = 'HTTP ' + r.status;
    } catch (e) { why = (e.cause && e.cause.code) || e.name + ': ' + e.message; }
    await new Promise((res) => setTimeout(res, 2000 * (i + 1)));
  }
  throw new Error('Failed (' + why + '): ' + url);
}

// Relative SVG path with 4-decimal map units (about 1.5 feet at county scale).
function pathOf(geom) {
  const polys = geom.type === 'Polygon' ? [geom.coordinates] : geom.type === 'MultiPolygon' ? geom.coordinates : [];
  let d = '', minx = Infinity, miny = Infinity, maxx = -Infinity, maxy = -Infinity;
  for (const poly of polys) for (const ring of poly) {
    const pts = ring.map((c) => projection(c)).filter(Boolean).map(([x, y]) => [r4(x), r4(y)]);
    if (pts.length < 3) continue;
    let [px, py] = pts[0];
    d += 'M' + px + ',' + py;
    for (const [x, y] of pts.slice(1, -1)) {
      const dx = r4(x - px), dy = r4(y - py);
      if (dx || dy) d += 'l' + dx + ',' + dy;
      px = x; py = y;
      minx = Math.min(minx, x); miny = Math.min(miny, y); maxx = Math.max(maxx, x); maxy = Math.max(maxy, y);
    }
    d += 'z';
  }
  return { d, box: [minx, miny, maxx, maxy] };
}

const failed = [];
for (const c of cfg.counties) {
 try {
  const tiles = new Map();
  const years = {};
  let n = 0, off = 0, minx = Infinity, miny = Infinity, maxx = -Infinity, maxy = -Infinity;
  for (;;) {
    const q = `${c.service}/query?where=${encodeURIComponent(c.where || '1=1')}&outFields=${Object.values(c.fields).join(',')}&outSR=4326&f=geojson&orderByFields=OBJECTID&resultRecordCount=1000&resultOffset=${off}&geometryPrecision=6`;
    const g = await getJson(q);
    const feats = g.features || [];
    for (const f of feats) {
      if (!f.geometry) continue;
      const { d, box } = pathOf(rewind(f.geometry));
      if (!d || !isFinite(box[0])) continue;
      const cx = (box[0] + box[2]) / 2, cy = (box[1] + box[3]) / 2;
      const k = Math.floor(cx / G) + '_' + Math.floor(cy / G);
      if (!tiles.has(k)) tiles.set(k, []);
      const P = f.properties, F = c.fields;
      const lot = { p: String(P[F.pin] ?? '').trim(), a: num(P[F.acres], 2), d };
      if (F.value) { lot.v = num(P[F.value]); lot.s = num(P[F.assessed]); const sp = num(P[F.specials], 2), sw = num(P[F.waste], 2); if (sp) lot.sp = sp; if (sw) lot.sw = sw; }
      else if (F.land) { const s = (num(P[F.land]) || 0) + (num(P[F.structures]) || 0); if (s) lot.s = s; } // California: assessed value = land + structures (Prop 13)
      if (F.tra && /^[0-9-]{3,8}$/.test(String(P[F.tra] ?? '').trim())) lot.t = String(P[F.tra]).trim();
      if (F.class && /^[A-Z]{1,3}$/.test(String(P[F.class] ?? ''))) lot.c = String(P[F.class]);
      if (F.year && P[F.year]) years[P[F.year]] = (years[P[F.year]] || 0) + 1;
      tiles.get(k).push(lot);
      minx = Math.min(minx, box[0]); miny = Math.min(miny, box[1]); maxx = Math.max(maxx, box[2]); maxy = Math.max(maxy, box[3]);
      n++;
    }
    off += feats.length;
    if (feats.length < 1000) break;
    if (check && off >= 20000) break; // pull requests check a sample
  }
  const sizes = [...tiles.values()].map((t) => JSON.stringify(t).length);
  console.log(`${c.id}: ${n} parcels${check ? ' (sample)' : ''}, ${tiles.size} tiles, largest ${Math.round(Math.max(...sizes) / 1024)} KB, total ${Math.round(sizes.reduce((a, b) => a + b, 0) / 1024)} KB`);
  if (!n) throw new Error(`${c.id}: no parcels`);
  if (!check) {
    const dir = `data/lots/${c.id}`;
    fs.rmSync(dir, { recursive: true, force: true });
    fs.mkdirSync(`${dir}/t`, { recursive: true });
    fs.writeFileSync(`${dir}/index.json`, JSON.stringify({
      format: 'lots-index/1', id: c.id, state: c.state, county: c.county, grid: G,
      bbox: [minx, miny, maxx, maxy].map(r4), tiles: [...tiles.keys()].sort(), count: n,
      lookup: c.lookup, base_rate: c.base_rate || null, year: Number(Object.keys(years).sort((x, y) => years[y] - years[x])[0]) || null,
      source: { name: c.source_name || `${c.id} county GIS parcels`, url: c.service, kept: c.kept || 'PIN, acres, class, appraised and assessed value, specials, solid waste fee; no names or addresses' },
      built: new Date().toISOString().slice(0, 10)
    }));
    for (const [k, t] of tiles) fs.writeFileSync(`${dir}/t/${k}.json`, JSON.stringify({ format: 'lots/1', lots: t }));
  }
 } catch (e) { failed.push(c.id); console.error(`${c.id}: skipped, ${e.message}`); } // one county's server being down should not stop the others
}
if (failed.length === cfg.counties.length) throw new Error('Every county failed: ' + failed.join(', '));
if (failed.length) console.log('::warning::Lots skipped for ' + failed.join(', ') + ' (their old files are kept).');
