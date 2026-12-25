// Turns official district boundaries (GeoJSON, lon/lat) into small SVG paths on the same
// Albers USA 975x610 map the website uses (us-atlas: geoAlbersUsa().scale(1300).translate([487.5, 305])).
import { geoAlbersUsa, geoPath } from 'd3-geo';
import { topology } from 'topojson-server';
import { presimplify, simplify, quantile } from 'topojson-simplify';
import { feature } from 'topojson-client';

export const projection = geoAlbersUsa().scale(1300).translate([487.5, 305]);

export const LAYERS = {
  cd:   { label: 'U.S. House', id: (p) => p.CD119FP, name: (p) => (p.CD119FP === '00' ? 'At-large district' : 'District ' + Number(p.CD119FP)) },
  sldu: { label: 'State Senate', id: (p) => p.SLDUST, name: (p) => 'District ' + Number(p.SLDUST) },
  sldl: { label: 'State House', id: (p) => p.SLDLST, name: (p) => 'District ' + Number(p.SLDLST) },
  unsd: { label: 'School district', id: (p) => p.UNSDLEA, name: (p) => p.NAME, num: (p) => ((/(\d+)\s*$/.exec(p.NAME || '') || [])[1] || null) }
};

const round = (s) => (s ? s.replace(/(\d+\.\d)\d+/g, '$1') : '');
const round2 = (s) => (s ? s.replace(/(\d+\.\d\d)\d+/g, '$1') : '');

export function encodeLayer(key, geojson, keep = 0.5) {
  const L = LAYERS[key];
  const feats = geojson.features.filter((f) => f.geometry && L.id(f.properties) && !/^Z+$/.test(L.id(f.properties)));
  let topo = topology({ layer: { type: 'FeatureCollection', features: feats } }, 1e5);
  topo = presimplify(topo);
  topo = simplify(topo, quantile(topo, 1 - keep));
  const path = geoPath(projection);
  const out = feature(topo, topo.objects.layer).features.map((f) => {
    const b = path.bounds(f);
    const c = path.centroid(f);
    const row = { id: L.id(f.properties), name: L.name(f.properties), d: round(path(f)), bbox: b.flat().map((v) => Math.round(v * 10) / 10), c: c.map((v) => Math.round(v * 10) / 10) };
    if (L.num) row.num = L.num(f.properties);
    return row;
  }).filter((r) => r.d && isFinite(r.c[0]));
  out.sort((a, b) => a.id.localeCompare(b.id));
  return { label: L.label, features: out };
}

// d3 draws on a sphere and reads rings by direction: outer rings must run clockwise, holes counterclockwise.
// ArcGIS GeoJSON uses the opposite (RFC 7946), which d3 would draw as "the whole world except this place".
function ringArea(r) { let a = 0; for (let i = 0; i < r.length - 1; i++) a += (r[i + 1][0] - r[i][0]) * (r[i + 1][1] + r[i][1]); return a; } // > 0 means clockwise
function fixRings(poly) { return poly.map((ring, i) => { const cw = ringArea(ring) > 0; return (i === 0) === cw ? ring : ring.slice().reverse(); }); }
export function rewind(geometry) {
  if (!geometry) return geometry;
  if (geometry.type === 'Polygon') return { ...geometry, coordinates: fixRings(geometry.coordinates) };
  if (geometry.type === 'MultiPolygon') return { ...geometry, coordinates: geometry.coordinates.map(fixRings) };
  return geometry;
}

// Any boundary layer with an id field and a name field (used for county taxing districts).
export function encodeGeneric(label, geojson, idField, nameField, keep = 0.6) {
  const feats = geojson.features.filter((f) => f.geometry && f.properties[idField]).map((f) => ({ ...f, geometry: rewind(f.geometry) }));
  if (!feats.length) return { label, features: [] };
  let topo = topology({ layer: { type: 'FeatureCollection', features: feats } }, 1e5);
  topo = presimplify(topo);
  topo = simplify(topo, quantile(topo, 1 - keep));
  const path = geoPath(projection);
  const out = feature(topo, topo.objects.layer).features.map((f) => {
    const b = path.bounds(f);
    const c = path.centroid(f);
    return { id: String(f.properties[idField]), name: String(f.properties[nameField] || f.properties[idField]).trim(), d: round2(path(f)), bbox: b.flat().map((v) => Math.round(v * 100) / 100), c: c.map((v) => Math.round(v * 100) / 100) };
  }).filter((r) => r.d && isFinite(r.c[0]));
  out.sort((a, b) => a.name.localeCompare(b.name));
  return { label, features: out };
}

export { geoContains, geoBounds } from 'd3-geo';
export * as shapefile from 'shapefile';
