// Downloads Census TIGER/Line roads for each county and writes small street files for the website map:
//   data/streets/<id>/major.json   highways and main roads (shown when a county is in view)
//   data/streets/<id>/t/<i>_<j>.json   every street, cut into square tiles (shown when zoomed in)
//   data/streets/<id>/index.json   the tile grid
// Runs in GitHub Actions. Usage: node build.mjs [--check]
import fs from 'fs';
import path from 'path';
import { execSync } from 'child_process';
import { projection, shapefile } from '../districts/encode.mjs';

const cfg = JSON.parse(fs.readFileSync(new URL('./counties.json', import.meta.url)));
const check = process.argv.includes('--check');
const V = cfg.vintage, G = cfg.grid;
const MAJOR = new Set(['S1100', 'S1200']);           // primary and secondary roads
const SKIP = new Set(['S1500', 'S1710', 'S1720', 'S1730', 'S1740', 'S1750', 'S1780', 'S1820', 'S1830']); // 4WD trails, walkways, stairs, alleys, private service drives, parking, bike paths, bridle paths

const r3 = (v) => Math.round(v * 1000) / 1000;
function projectLine(coords) {
  const out = [];
  for (const c of coords) { const p = projection(c); if (p) out.push([r3(p[0]), r3(p[1])]); }
  // drop repeated points after rounding
  return out.filter((p, i) => i === 0 || p[0] !== out[i - 1][0] || p[1] !== out[i - 1][1]);
}
const dOf = (lines) => lines.filter((l) => l.length > 1).map((l) => 'M' + l.map((p) => p.join(',')).join('L')).join('');

for (const c of cfg.counties) {
  const file = `tl_${V}_${c.fips}_roads.zip`;
  const url = `https://www2.census.gov/geo/tiger/TIGER${V}/ROADS/${file}`;
  const tmp = fs.mkdtempSync('/tmp/roads-');
  execSync(`curl -sSfL -o ${tmp}/r.zip ${url} && unzip -o -q ${tmp}/r.zip -d ${tmp}`);
  const shp = fs.readdirSync(tmp).find((f) => f.endsWith('.shp'));
  const src = await shapefile.read(path.join(tmp, shp), path.join(tmp, shp.replace(/\.shp$/, '.dbf')));
  const major = new Map();   // name -> lines
  const tiles = new Map();   // "i_j" -> Map(name -> lines)
  let minx = Infinity, miny = Infinity, maxx = -Infinity, maxy = -Infinity, kept = 0;
  for (const f of src.features) {
    const p = f.properties, m = p.MTFCC;
    if (SKIP.has(m) || !f.geometry) continue;
    const parts = f.geometry.type === 'MultiLineString' ? f.geometry.coordinates : [f.geometry.coordinates];
    const name = (p.FULLNAME || '').trim() || 'Unnamed road';
    for (const part of parts) {
      const line = projectLine(part);
      if (line.length < 2) continue;
      kept++;
      for (const [x, y] of line) { minx = Math.min(minx, x); miny = Math.min(miny, y); maxx = Math.max(maxx, x); maxy = Math.max(maxy, y); }
      if (MAJOR.has(m)) { if (!major.has(name)) major.set(name, []); major.get(name).push(line); }
      // a line goes into every tile its points touch (lines are short; this keeps tiles simple)
      const keys = new Set(line.map(([x, y]) => Math.floor(x / G) + '_' + Math.floor(y / G)));
      for (const k of keys) {
        if (!tiles.has(k)) tiles.set(k, new Map());
        const t = tiles.get(k);
        if (!t.has(name)) t.set(name, []);
        t.get(name).push(line);
      }
    }
  }
  const pack = (mp, kind) => ({ format: 'streets/1', kind, roads: [...mp.entries()].map(([n, lines]) => ({ n, d: dOf(lines) })) });
  const index = {
    format: 'streets-index/1', id: c.id, state: c.state, county: c.county, grid: G,
    bbox: [minx, miny, maxx, maxy].map(r3), tiles: [...tiles.keys()].sort(),
    source: { name: `U.S. Census Bureau TIGER/Line ${V} roads`, url }, built: new Date().toISOString().slice(0, 10)
  };
  const majorJson = JSON.stringify(pack(major, 'major'));
  const sizes = [...tiles.values()].map((t) => JSON.stringify(pack(t, 'tile')).length);
  console.log(`${c.id}: ${kept} road pieces, ${major.size} major road names (${Math.round(majorJson.length / 1024)} KB), ${tiles.size} tiles, largest ${Math.round(Math.max(...sizes) / 1024)} KB, all tiles ${Math.round(sizes.reduce((a, b) => a + b, 0) / 1024)} KB`);
  if (!kept) throw new Error(`${c.id}: no roads`);
  if (!check) {
    const dir = `data/streets/${c.id}`;
    fs.rmSync(dir, { recursive: true, force: true });
    fs.mkdirSync(`${dir}/t`, { recursive: true });
    fs.writeFileSync(`${dir}/index.json`, JSON.stringify(index));
    fs.writeFileSync(`${dir}/major.json`, majorJson);
    for (const [k, t] of tiles) fs.writeFileSync(`${dir}/t/${k}.json`, JSON.stringify(pack(t, 'tile')));
  }
}
