import {test} from 'node:test';
import assert from 'node:assert/strict';
import {buildModel} from './model.js';
import {makeTables} from './layout.js';
import {decodePreferences,encodePreferences,choose,stopCatalog} from './preferences.js';
const t=(line,stopNames,start)=>({line,order:'1',stops:stopNames.map((name,i)=>({name,time:'10:'+String(start+i).padStart(2,'0')}))});
const d={version:1,date:'2026-01-01',trips:[t('1',['A','B','C','D'],0),t('1',['D','C','B','A'],10),t('1',['A','B','C','D'],20),t('2',['D','B','E'],30)]};
test('line-wide user selection across both directions and isolated from other lines',()=>{
 const p=new Map();choose(p,'1','B','show');choose(p,'1','C','hide');choose(p,'1','A','hide');
 const m=buildModel(d,{stopPreferences:p});
 const first=m.segments[0];assert.ok(first.trips.flatMap(t=>t.stops).filter(s=>s.name==='B').every(s=>s.required));
 assert.ok(first.trips.flatMap(t=>t.stops).filter(s=>s.name==='C').every(s=>s.hidden));
 assert.ok(first.trips.flatMap(t=>t.stops).filter(s=>s.name==='A').every(s=>s.required&&!s.hidden));
 assert.equal(m.segments[1].trips[0].stops.find(s=>s.name==='B').choice,'auto');
 const tables=makeTables(first);
 assert.ok(tables.every(t=>t.rows.some(r=>r.name==='B')&&!t.rows.some(r=>r.name==='C')));
 assert.ok(stopCatalog(m)[0].stops.find(s=>s.name==='A').essential);
});
test('preferences round-trip, reset to automatic and malformed values ignored',()=>{
 const p=decodePreferences([['1',[[' B ','show'],['C','bad']]],['__proto__',[['X','hide']]]]);
 assert.equal(p.get('1').get('b'),'show');assert.equal(p.get('1').has('c'),false);
 assert.deepEqual(encodePreferences(decodePreferences(encodePreferences(p))),encodePreferences(p));
 choose(p,'1','B','auto');assert.equal(p.has('1'),false);
 assert.equal(p.get('__proto__').get('x'),'hide');
});
