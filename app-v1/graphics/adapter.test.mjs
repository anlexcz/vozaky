import {test} from 'node:test';
import assert from 'node:assert/strict';
import {adaptCirculation,buildCirculationModel} from './adapter.mjs';
const stop=(name,time,events=[],extra={})=>({name,time,km:1.234,events,...extra});
const input=()=>({version:'1.0',date:'2026-12-31',lines:[6,93],order:58,public:false,note:'private',trips:[
{id:1,line:6,stops:[stop('A','23:00'),stop('B','23:26',['duty_start']),stop('C','24:01',['chain','break_start'],{arrival:'23:59'})]},
{id:2,line:93,stops:[stop('C','24:15',['break_end']),stop('B','24:30'),stop('D','30:30',['duty_end']),stop('E','30:40')]}]});
test('projection preserves chronology, occurrences, order and events without private metadata',()=>{
 const data=input(),before=JSON.stringify(data),a=adaptCirculation(data);
 assert.equal(a.version,1);assert.equal(a.trips[1].order,58);
 assert.deepEqual(a.trips[0].stops[2].events,['chain','break_start']);
 assert.equal(a.trips[0].stops[2].arrival,'23:59');
 assert.equal(a.trips[1].stops[0].name,'C');
 assert.equal(a.trips[1].stops[2].time,'30:30');
 assert.equal(JSON.stringify(data),before);
 assert.ok(!JSON.stringify(a).includes('"km"'));assert.ok(!('note' in a));assert.ok(!('public' in a));
 a.trips[0].stops[2].events.push('return_end');assert.equal(data.trips[0].stops[2].events.length,2);
});
test('legacy model receives personal scope and midnight BP',()=>{
 const m=buildCirculationModel(input());
 assert.deepEqual(m.lines,['6','93']);assert.equal(m.from,'23:26');assert.equal(m.to,'30:30');
 assert.ok(m.rows.some(r=>r.kind==='break'&&r.label==='BP · 16 min'));
 assert.ok(!m.rows.some(r=>r.name==='A'||r.name==='E'));
 assert.ok(buildCirculationModel(input(),{own:false}).rows.some(r=>r.name==='A'));
});
test('simultaneous markers preserved and processed in contract order',()=>{
 const d=input();d.trips[1].stops[1].events.push('duty_end','duty_start');
 assert.deepEqual(adaptCirculation(d).trips[1].stops[1].events,['duty_end','duty_start']);
 assert.equal(buildCirculationModel(d).invalidDuty,false);
});
test('rejects wrong version, invalid time and unknown event',()=>{
 for(const change of [d=>d.version=1,d=>d.trips[0].stops[0].time='24:60',d=>d.trips[0].stops[0].events=['unknown']]){
 const d=input();change(d);assert.throws(()=>adaptCirculation(d));
 }
});

test('operational events protect occurrences and force safe timeline rendering',()=>{
 const d=input();d.trips[1].stops[1].events=['transfer_start'];d.trips[1].stops[2].events.push('transfer_end');
 const m=buildCirculationModel(d,{stopPreferences:new Map([['93',new Map([['b','hide']])]])});
 assert.ok(m.rows.some(r=>r.event==='chain'));assert.ok(m.rows.some(r=>r.event==='transfer_start'));
 assert.ok(m.rows.some(r=>r.name==='B'&&r.line==='93'&&r.required&&!r.hidden));
 assert.ok(m.segments.every(s=>!s.tableAllowed));
});
test('same occurrence break start and end preserves interval',()=>{
 const d=input();d.trips[0].stops[2].events=['chain'];d.trips[1].stops[0].events=['break_start','break_end'];d.trips[1].stops[0].arrival='24:05';
 assert.ok(buildCirculationModel(d).rows.some(r=>r.kind==='break'&&r.minutes===undefined&&r.label==='BP · 10 min'));
});

test('technical depot sections survive personal filtering and cross-trip boundaries',()=>{
 const d=input();
 d.trips[0].stops[0].events=['departure_start'];
 d.trips[0].stops[1].events.push('departure_end');
 d.trips[1].stops[1].events=['return_start'];
 d.trips[1].stops[2].events=[];
 d.trips[1].stops[3].events=['return_end','duty_end'];
 const m=buildCirculationModel(d);
 assert.equal(m.rows.find(r=>r.name==='D').section,'return');
 assert.equal(m.rows.find(r=>r.name==='E').section,'return');
 assert.equal(m.rows.find(r=>r.name==='B'&&r.line==='6').section,'departure');
 assert.ok(m.segments.every(s=>!s.tableAllowed));
});

test('untimed return preserves personal scope and hides distance fields',()=>{
 const d=input();d.trips[1].stops[2].events=['return_start'];
 const end=d.trips[1].stops[3];end.events=['return_end','duty_end'];delete end.time;end.loop=.306;end.depot=.655;
 const a=adaptCirculation(d);assert.equal(a.trips[1].stops[3].time,null);
 assert.ok(!('loop' in a.trips[1].stops[3])&&!('depot' in a.trips[1].stops[3]));
 const m=buildCirculationModel(d);assert.equal(m.invalidDuty,false);assert.equal(m.to,null);
 assert.ok(m.rows.some(r=>r.name==='E'&&r.section==='return'&&r.departure===null));
 delete d.trips[0].stops[0].time;assert.throws(()=>adaptCirculation(d));
});
