// Downloads a county's official taxing district boundaries (ArcGIS REST, public) and its mill levy sheet,
// and writes data/taxing/<id>.json plus the levy sheet as text in data/taxing/sources/.
// Runs in GitHub Actions. Usage: node build.mjs [--check]
import fs from 'fs';
import { execSync } from 'child_process';
import { encodeGeneric, rewind, geoContains, geoBounds } from '../districts/encode.mjs';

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
  const raw = {};
  for (const [key, L] of Object.entries(c.layers)) {
    const { geojson, idField, nameField } = await layerGeojson(c.service, L.id);
    raw[key] = geojson.features.filter((f) => f.geometry && f.properties[idField]).map((f) => ({ id: String(f.properties[idField]), name: f.properties[nameField], f: { ...f, geometry: rewind(f.geometry) } }));
    layers[key] = encodeGeneric(L.label, geojson, idField, nameField);
    console.log(c.id, key, layers[key].features.length, `(${idField}, ${nameField})`);
  }
  if (!layers.city.features.length || !layers.unsd.features.length) throw new Error(`${c.id}: city or school layer empty`);
  verify(c, raw);
  const out = { format: 'taxing/1', id: c.id, state: c.state, county: c.county, name: c.name, built: today, source: { name: `${c.name} GIS, taxing authority boundaries`, url: c.service }, levy: { year: c.levy_year, pdf: c.levy_pdf, page: c.levy_page }, layers };
  if (check) { fs.mkdirSync('/tmp/taxing-check', { recursive: true }); fs.writeFileSync(`/tmp/taxing-check/${c.id}.json`, JSON.stringify(out)); }
  if (check) {
    // Pull requests also print the levy sheet as text, with line numbers, so a new year's levy table can be built and checked.
    execSync(`curl -sSfL -o /tmp/levy.pdf "${c.levy_pdf}" && pdftotext -layout /tmp/levy.pdf /tmp/taxing-check/${c.id}-levy-${c.levy_year}.txt`);
    const txt = fs.readFileSync(`/tmp/taxing-check/${c.id}-levy-${c.levy_year}.txt`, 'utf8').split('\n');
    console.log(`--- ${c.id} levy sheet ${c.levy_year} (${txt.length} lines) ---`);
    txt.forEach((l, i) => console.log(String(i + 1).padStart(4) + '| ' + l));
  }
  if (!check) {
    fs.writeFileSync(`data/taxing/${c.id}.json`, JSON.stringify(out));
    // Keep the official levy sheet as text, so levies can be checked line by line.
    execSync(`curl -sSfL -o /tmp/levy.pdf "${c.levy_pdf}" && pdftotext -layout /tmp/levy.pdf data/taxing/sources/${c.id}-levy-${c.levy_year}.txt`);
  }
}

// Check the levy table: at a point inside each city, add up every district that contains it (the same rule
// the website uses) and compare with the Clerk's TOTAL LEVY for that city. Reports; does not fail the build.
function verify(c, raw) {
  const lf = `data/taxing/${c.id}-levies-${c.levy_year}.json`;
  if (!fs.existsSync(lf)) { console.log('No levy table yet:', lf); return; }
  const L = JSON.parse(fs.readFileSync(lf, 'utf8'));
  const cw = L.countywide.reduce((a, x) => a + x.mills, 0);
  let ok = 0, n = 0;
  for (const city of raw.city) {
    const want = L.layers.city[city.id] && L.layers.city[city.id].check_total;
    if (!want) continue;
    n++;
    const [[x0, y0], [x1, y1]] = geoBounds(city.f);
    let best = null;
    for (let i = 0; i < 400 && !(best && Math.abs(best - want) < 0.0015); i++) {
      const p = [x0 + Math.random() * (x1 - x0), y0 + Math.random() * (y1 - y0)];
      if (!geoContains(city.f, p)) continue;
      let tot = cw;
      for (const [k, feats] of Object.entries(raw)) {
        for (const d of feats) {
          if (!geoContains(d.f, p)) continue;
          const row = L.layers[k] && L.layers[k][d.id];
          if (!row || typeof row.mills !== 'number') continue;
          tot += (k === 'township' || k === 'recreation') && typeof row.city_mills === 'number' ? row.city_mills : row.mills;
        }
      }
      tot = Math.round(tot * 1000) / 1000;
      if (best === null || Math.abs(tot - want) < Math.abs(best - want)) best = tot;
    }
    const match = best !== null && Math.abs(best - want) < 0.0015;
    if (match) ok++;
    console.log(`verify ${city.name}: computed ${best} vs Clerk ${want} ${match ? 'OK' : 'DIFFERENT'}`);
  }
  console.log(`verify: ${ok} of ${n} city totals match the Clerk's sheet`);
}
