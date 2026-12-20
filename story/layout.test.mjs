import {test} from 'node:test';
import assert from 'node:assert/strict';
import {buildModel} from './model.js';
import {makeTables,makeArrowTables,planBlocks,selectDistributedRows,emphasizedRow} from './layout.js';
const stop=(name,time,extra={})=>({name,time,...extra});
const trip=(line,names,start,extra={})=>({line,order:'1',id:String(start),stops:names.map((n,i)=>stop(n,String(Math.floor((start+i*2)/60)).padStart(2,'0')+':'+String((start+i*2)%60).padStart(2,'0'))),...extra});
const doc=trips=>({version:1,date:'2026-01-01',label:'Test',coverage:'full',trips});
test('opposite directions align real occurrences and column times',()=>{
 const input=doc([trip('1',['A','B','C'],600),trip('1',['C','B','A'],620),trip('1',['A','B','C'],640),trip('1',['C','B','A'],660)]);
 const m=buildModel(input);const tables=makeTables(m.segments[0],{density:'all'});
 assert.equal(tables.length,2);assert.deepEqual(tables.map(t=>t.rows.map(r=>r.name)),[['A','B','C'],['C','B','A']]);
 assert.deepEqual(tables[0].rows[1].cells.map(c=>c.departure),['10:02','10:42']);
 assert.deepEqual(tables[1].trips.map(t=>t.ref),[1,3]);
});
test('hybrid plan and mode override',()=>{
 const input=doc([trip('1',['A','B','C'],600),trip('1',['C','B','A'],620),trip('1',['A','B','C'],640),trip('2',['C','D','E'],660)]);
 const m=buildModel(input);assert.deepEqual(planBlocks(m).map(b=>b.kind),['table','timeline']);assert.ok(planBlocks(m,'timeline').every(b=>b.kind==='timeline'));
});
test('strict alternating recurring lines can be shown as two labelled tables',()=>{
 const m=buildModel(doc(Array.from({length:6},(_,i)=>trip(i%2?'6':'5',i%2?['C','B','A']:['A','B','C'],600+i*20))));
 const p=planBlocks(m);assert.deepEqual(p.map(b=>b.kind),['table','table']);assert.deepEqual(p.map(b=>b.line),['5','6']);assert.ok(p.every(b=>b.showLine));
 assert.deepEqual(p[0].tables[0].trips.map(t=>t.ref),[0,2,4]);
});
test('loop and ambiguous route fall back; adjacent repeated platforms preserved',()=>{
 let m=buildModel(doc([trip('1',['A','B','A','C'],600),trip('1',['C','A','B','A'],620),trip('1',['A','B','A','C'],640)]));
 assert.equal(makeTables(m.segments[0]),null);
 m=buildModel(doc([trip('1',['A','B','B','C'],600),trip('1',['C','B','A'],620),trip('1',['A','B','B','C'],640)]));
 const tables=makeTables(m.segments[0],{density:'all'});assert.equal(tables[0].rows.filter(r=>r.name==='B').length,2);
});
test('BP and separate arrivals remain protected; no regroup across long interruption',()=>{
 const a=trip('1',['A','B','C'],600),b=trip('1',['C','B','A'],620),c=trip('1',['A','B','C'],640);
 a.stops[1].arrival='10:01';a.stops[2].break='start';b.stops[0].break='end';
 const m=buildModel(doc([a,b,c,trip('1',['C','A'],800)]));assert.equal(m.segments.length,2);
 const table=makeTables(m.segments[0],{density:'minimum'});assert.ok(table[0].rows.some(r=>r.name==='B'&&r.required));assert.equal(table[0].rows.find(r=>r.name==='C').cells[0].bpMark,'start');
 assert.ok(m.segments[0].rows.some(r=>r.kind==='break'));assert.ok(m.segments[1].prefix.some(r=>r.kind==='gap'));
});
test('arrow tables retain chronological columns, actual directions and times across blocks',()=>{
 const m=buildModel(doc(Array.from({length:6},(_,i)=>trip('1',i%2?['C','B','A']:['A','B','C'],600+i*20))));
 const tables=makeArrowTables(m.segments[0],{density:'all'});
 assert.deepEqual(tables.map(t=>t.trips.map(t=>t.ref)),[[0,1,2,3],[4,5]]);
 assert.deepEqual(tables.map(t=>t.trips.map(t=>t.direction)),[['down','up','down','up'],['down','up']]);
 assert.deepEqual(tables[0].rows.map(r=>r.name),['A','B','C']);
 assert.deepEqual(tables[0].rows[1].cells.map(c=>c.departure),['10:02','10:22','10:42','11:02']);
 assert.equal(planBlocks(m,'arrows')[0].tables[0].axis,true);
});
test('arrow direction follows actual route, not alternating index; unsafe alignments fall back',()=>{
 let m=buildModel(doc([trip('1',['A','B','C'],600),trip('1',['A','B','C'],620),trip('1',['C','B','A'],640)]));
 assert.deepEqual(makeArrowTables(m.segments[0])[0].trips.map(t=>t.direction),['down','down','up']);
 m=buildModel(doc([trip('1',['A','B','A','C'],600),trip('1',['C','A','B','A'],620)]));
 assert.equal(makeArrowTables(m.segments[0]),null);
 assert.equal(planBlocks(m,'arrows')[0].kind,'timeline');
});
test('adjacent duplicate platform calls retain both actual times on a reverse axis',()=>{
 const m=buildModel(doc([trip('10',['A','B','C','D'],600),trip('10',['D','C','B','B','A'],620)]));
 const t=makeArrowTables(m.segments[0],{density:'all'})[0];
 assert.deepEqual(t.trips.map(x=>x.direction),['down','up']);
 const repeated=t.rows.filter(r=>r.name==='B');
 assert.equal(repeated.length,2);
 assert.deepEqual(repeated.map(r=>r.cells[1].departure),['10:26','10:24']);
 assert.equal(repeated.filter(r=>r.cells[0]).length,1);
});
test('short depot leg, regular return pairs and two night trips remain chronological',()=>{
 const regular=['A','B','C','D','E','F','I'];
 const trips=[trip('10',['Depot','B','A'],500),...Array.from({length:6},(_,i)=>trip('10',i%2?[...regular].reverse():regular,520+i*20)),trip('93',['A','G','H'],650),trip('93',['H','G','A'],670)];
 const blocks=planBlocks(buildModel(doc(trips)),'arrows','all');
 assert.deepEqual(blocks.map(b=>b.kind),['table','transition','table']);
 assert.deepEqual(blocks[0].tables.map(t=>t.trips.map(t=>t.ref)),[[0,1,2],[3,4,5,6]]);
 assert.deepEqual(blocks[0].tables[0].trips.map(t=>t.direction),['up','down','up']);
 assert.ok(blocks[0].tables[0].rows.findIndex(r=>r.name==='Depot')<blocks[0].tables[0].rows.findIndex(r=>r.name==='F'));
 assert.equal(blocks[2].showLine,false);
});

test('automatic selection fills route gaps, preserves explicitly shown rows and excludes hidden rows',()=>{
 const rows=Array.from({length:21},(_,position)=>({name:'Stop '+position,position,required:[0,20,3].includes(position),hidden:position===10}));
 const [chosen]=selectDistributedRows([{line:'17',rows,cost:()=>1}],6);
 const positions=chosen.map(r=>r.position);
 assert.equal(positions.length,6);
 assert.ok([0,3,20].every(p=>positions.includes(p)));
 assert.ok(!positions.includes(10));
 assert.ok(positions.some(p=>p>=6&&p<=12));
 assert.ok(positions.some(p=>p>=14&&p<=18));
 assert.ok(positions.slice(1).every((p,i)=>p-positions[i]<=7));
 assert.equal(selectDistributedRows([{line:'17',rows,cost:()=>2}],5),null);
});
test('visibility and typography are independent',()=>{
 assert.equal(emphasizedRow({cells:[{required:true,choice:'show',terminal:false},null]}),false);
 assert.equal(emphasizedRow({cells:[{required:true,bpMark:'start'}]}),false);
 assert.equal(emphasizedRow({cells:[{required:true,arrival:'12:00',departure:'12:01'}]}),false);
 assert.equal(emphasizedRow({cells:[{terminal:true},null]}),true);
 assert.equal(emphasizedRow({cells:[{mark:'start'}]}),true);
});
