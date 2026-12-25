// Downloads official Census cartographic boundary files and writes data/districts/<ST>.json.
// Runs in GitHub Actions (which can reach census.gov). Usage: node build.mjs [--check]
import fs from 'fs';
import path from 'path';
import { execSync } from 'child_process';
import * as shapefile from 'shapefile';
import { encodeLayer } from './encode.mjs';

const cfg = JSON.parse(fs.readFileSync(new URL('./states.json', import.meta.url)));
const V = cfg.vintage;
const BASE = `https://www2.census.gov/geo/tiger/GENZ${V}/shp/`;
const tmp = fs.mkdtempSync('/tmp/districts-');

async function load(file) {
  const zip = path.join(tmp, file);
  if (!fs.existsSync(zip)) execSync(`curl -sSfL -o ${zip} ${BASE}${file}`);
  const dir = zip.replace(/\.zip$/, '');
  execSync(`mkdir -p ${dir} && unzip -o -q ${zip} -d ${dir}`);
  const shp = fs.readdirSync(dir).find((f) => f.endsWith('.shp'));
  return shapefile.read(path.join(dir, shp), path.join(dir, shp.replace(/\.shp$/, '.dbf')));
}

const today = new Date().toISOString().slice(0, 10);
const cd = await load(`cb_${V}_us_cd119_500k.zip`);
for (const st of cfg.states) {
  const files = { sldu: `cb_${V}_${st.fips}_sldu_500k.zip`, sldl: `cb_${V}_${st.fips}_sldl_500k.zip`, unsd: `cb_${V}_${st.fips}_unsd_500k.zip` };
  const layers = {
    cd: encodeLayer('cd', { type: 'FeatureCollection', features: cd.features.filter((f) => f.properties.STATEFP === st.fips) }, 0.6)
  };
  for (const [k, f] of Object.entries(files)) {
    try { layers[k] = encodeLayer(k, await load(f), 0.5); }
    catch (e) { if (k !== 'unsd') throw e; console.log(`${st.abbr}: no school district file (${f}); skipped`); }
  }
  const out = {
    format: 'districts/1', state: st.abbr, built: today,
    source: { name: `U.S. Census Bureau, ${V} cartographic boundary files (1:500,000)`, url: BASE, files: [`cb_${V}_us_cd119_500k.zip`, ...Object.entries(files).filter(([k]) => layers[k]).map(([, f]) => f)] },
    layers
  };
  const counts = Object.fromEntries(Object.entries(layers).map(([k, l]) => [k, l.features.length]));
  console.log(st.abbr, JSON.stringify(counts));
  if (!counts.cd || !counts.sldu || !counts.sldl) throw new Error(`${st.abbr}: a layer came back empty`);
  if (!process.argv.includes('--check')) fs.writeFileSync(`data/districts/${st.abbr}.json`, JSON.stringify(out));
}
