import assert from 'node:assert/strict';
import test from 'node:test';
import { encodeLayer, projection } from './encode.mjs';

const sq = (x, y, s) => ({ type: 'Polygon', coordinates: [[[x, y], [x, y + s], [x + s, y + s], [x + s, y], [x, y]]] });

test('projection matches the website map: Wichita lands inside the Sedgwick County box', () => {
  const [x, y] = projection([-97.33, 37.69]);
  assert.ok(x > 466 && x < 478 && y > 323 && y < 333, `${x},${y}`);
});

test('state house layer: ids, names, paths, centroids; ZZ water areas dropped', () => {
  const fc = { type: 'FeatureCollection', features: [
    { type: 'Feature', properties: { SLDLST: '094' }, geometry: sq(-97.6, 37.6, 0.2) },
    { type: 'Feature', properties: { SLDLST: 'ZZZ' }, geometry: sq(-96, 37, 0.2) }
  ] };
  const l = encodeLayer('sldl', fc);
  assert.equal(l.label, 'State House');
  assert.equal(l.features.length, 1);
  assert.equal(l.features[0].name, 'District 94');
  assert.match(l.features[0].d, /^M/);
});

test('school district number pulled from the name', () => {
  const fc = { type: 'FeatureCollection', features: [{ type: 'Feature', properties: { UNSDLEA: '09000', NAME: 'Maize Unified School District 266' }, geometry: sq(-97.6, 37.7, 0.2) }] };
  assert.equal(encodeLayer('unsd', fc).features[0].num, '266');
});
