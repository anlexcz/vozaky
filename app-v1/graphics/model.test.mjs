import {test} from 'node:test';
import assert from 'node:assert/strict';
import {buildModel,displayTime,validate,departureOnly,abbreviate} from './model.js';
const doc=trips=>({version:1,date:'2026-01-01',label:'Test',coverage:'full',trips});
const trip=(line,stops,continuation)=>({id:line,line,order:'1',stops,continuation});
const s=(name,time,extra={})=>({name,time,...extra});
test('filters duty by occurrence and pairs BP across midnight and line changes',()=>{
 const input=doc([trip('1',[s('Před','23:00'),s('Nástup','23:40',{duty:'start'}),s('Konečná','23:59',{arrival:'23:58',break:'start'})]),trip('2',[s('Konečná','24:20',{break:'end'}),s('Odstup','24:38',{duty:'end'}),s('Po','24:50')])]);
 const copy=JSON.stringify(input);const m=buildModel(input);
 assert.deepEqual(m.lines,['1','2']);
 assert.equal(m.rows.find(x=>x.kind==='break').label,'BP · 22 min');
 assert.equal(m.rows.some(x=>x.name==='Před'||x.name==='Po'),false);
 assert.equal(m.from,'23:40');assert.equal(m.to,'24:38');
 const all=buildModel(input,{own:false,bp:false});
 assert.ok(all.rows.some(x=>x.name==='Před'));assert.ok(!all.rows.some(x=>x.kind==='break'));
 assert.equal(displayTime('24:20'),'00:20');assert.equal(JSON.stringify(input),copy);
});
test('joins identical terminal only, retains distinct stops and splits long waits',()=>{
 const a=doc([trip('1',[s('A','06:00'),s('B','06:10')]),trip('1',[s('B','06:20'),s('A','06:30')]),trip('1',[s('A','08:30'),s('C','08:40')])]);
 const m=buildModel(a);
 assert.equal(m.rows.filter(r=>r.name==='B').length,1);assert.equal(m.rows.find(r=>r.name==='B').departure,'06:20');
 assert.ok(m.rows.some(r=>r.kind==='gap'&&r.label==='120 min'));
 assert.equal(m.rows.filter(r=>r.name==='A').length,3);
 assert.ok(m.warnings.some(w=>w.includes('celý')));
});
test('invalid duty blocks own-only export, unknown time preserved, invalid input rejected',()=>{
 const a=doc([trip('1',[s('A','10:00',{duty:'start'}),s('B',null)])]);
 assert.equal(buildModel(a).invalidDuty,true);
 assert.equal(buildModel(a,{own:false}).rows.at(-1).departure,null);
 assert.equal(displayTime(null),'—');
 assert.throws(()=>validate({version:2,trips:[]}));
});
test('departure-only display keeps actual duty and break boundaries and source times',()=>{
 const input=doc([trip('1',[s('A','10:00',{duty:'start'}),s('B','10:16',{arrival:'10:15'}),s('C','10:22',{arrival:'10:21',break:'start'}),s('D','10:35',{break:'end'}),s('E','10:50',{arrival:'10:48',duty:'end'})])]);
 const model=buildModel(input), before=JSON.stringify(model), projected=departureOnly(model);
 const p=projected.segments[0].trips[0].stops;
 assert.deepEqual(p.map(r=>[r.arrival,r.departure]),[['10:00','10:00'],['10:16','10:16'],['10:21','10:21'],['10:35','10:35'],['10:48','10:48']]);
 assert.equal(projected.to,'10:48');
 assert.equal(projected.rows.find(r=>r.kind==='break').from,'10:21');
 assert.equal(JSON.stringify(model),before);
});
test('abbreviations handle Czech word boundaries and preserve proper names',()=>{
 assert.equal(abbreviate('Nábřeží Kapitána Jaroše'),'Nábř. Kpt. Jaroše');
 assert.equal(abbreviate('Nákladové nádraží Žižkov'),'Nákl. nád. Žižkov');
 assert.equal(abbreviate('Nádraží Holešovice'),'Nád. Holešovice');
 assert.equal(abbreviate('Nádražní'),'Nádražní');
});
