// Downloads a county's official taxing district boundaries (ArcGIS REST, public) and its mill levy sheet,
// and writes data/taxing/<id>.json plus the levy sheet as text in data/taxing/sources/.
// Runs in GitHub Actions. Usage: node build.mjs [--check]
import fs from 'fs';
import { execSync } from 'child_process';
import { encodeGeneric } from '../districts/encode.mjs';

const cfg = JSON.parse(fs.readFileSync(new URL('./counties.json', import.meta.url)));
const check = process.argv.includes('--check');
const today = new Date().toISOString().slice(0, 10);

async function getJson(url) {
  const r = await fetch(url, { headers: { 'User-Agent': 'RuntimeRepublic-Team-Registry' } });
  if (!r.ok) throw new Error(`${r.status} ${url}`);
  return r.json();
}

async function layerGeojson(service, id) {
  const meta = await getJson(`${service}/${id}?f=pjson`);
  const fields = (meta.fields || []).map((f) => f.name);
  const idField = fields.find((f) => /NO$/i.test(f)) || fields.find((f) => /CD$/i.test(f));
  const nameField = fields.find((f) => /NM$/i.test(f)) || idField;
  const feats = [];
  for (let off = 0; off < 20000; off += 1000) {
    const q = `${service}/${id}/query?where=1%3D1&outFields=*&outSR=4326&f=geojson&resultRecordCount=1000&resultOffset=${off}`;
    const g = await getJson(q);
    feats.push(...(g.features || []));
    if (!g.features || g.features.length < 1000) break;
  }
  return { geojson: { type: 'FeatureCollection', features: feats }, idField, nameField };
}

for (const c of cfg.counties) {
  const layers = {};
  for (const [key, L] of Object.entries(c.layers)) {
    const { geojson, idField, nameField } = await layerGeojson(c.service, L.id);
    layers[key] = encodeGeneric(L.label, geojson, idField, nameField);
    console.log(c.id, key, layers[key].features.length, `(${idField}, ${nameField})`);
  }
  if (!layers.city.features.length || !layers.unsd.features.length) throw new Error(`${c.id}: city or school layer empty`);
  const out = { format: 'taxing/1', id: c.id, state: c.state, county: c.county, name: c.name, built: today, source: { name: `${c.name} GIS, taxing authority boundaries`, url: c.service }, levy: { year: c.levy_year, pdf: c.levy_pdf, page: c.levy_page }, layers };
  if (check) { fs.mkdirSync('/tmp/taxing-check', { recursive: true }); fs.writeFileSync(`/tmp/taxing-check/${c.id}.json`, JSON.stringify(out)); }
  if (!check) {
    fs.writeFileSync(`data/taxing/${c.id}.json`, JSON.stringify(out));
    // Keep the official levy sheet as text, so levies can be checked line by line.
    execSync(`curl -sSfL -o /tmp/levy.pdf "${c.levy_pdf}" && pdftotext -layout /tmp/levy.pdf data/taxing/sources/${c.id}-levy-${c.levy_year}.txt`);
  }
}
