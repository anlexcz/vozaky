import fs from 'node:fs';
const run=function run(html,fixtures){
 const cut=(a,b)=>html.slice(html.indexOf(a),html.indexOf(b,html.indexOf(a)));
 const api=new Function(cut("function linked(","try{$('compact')")+cut("function minutes(","function normalizeTimes(")+cut("function ranges(","document.querySelectorAll(\'[data-density]\')")+cut("function ownOccurrences(","function render()")+cut("function flatStops(","function clearSection(")+";let data;const sectionKinds=[[\'pull_out\'],[\'pull_in\'],[\'break\'],[\'duty\'],[\'transfer\'],[\'diversion\'],[\'disruption\']];return {align,blocks,continuationColumns,orientBlock,minutes,displayTime,ranges,ownOccurrences,makeRailColor,records:t=>{data={trips:t};return sectionRecords()}}")();
 const results=[];
 for(const {id,input,expected:e} of fixtures.cases){const t=input.trips,original=JSON.stringify(t),m=api.align(t),p=api.continuationColumns(api.blocks(t)),checks=[];const check=(name,ok)=>checks.push({name,ok:!!ok});const eq=(a,b)=>JSON.stringify(a)===JSON.stringify(b);
 check("occurrences",t.every((x,i)=>m.paths[i].length===x.stops.length&&m.paths[i].every((v,j)=>v.stop===x.stops[j]&&m.maps[i].get(v.row)===v.stop)));check("immutable",JSON.stringify(t)===original);check("deterministic",eq(m.rows,api.align(t).rows));
 if(e.rows)check("rows",eq(m.rows,e.rows));if(e.rowsContain)check("rowsContain",e.rowsContain.every(n=>m.rows.includes(n)));if(e.empty)check("empty",e.empty.every(([id,n])=>!m.maps[t.findIndex(x=>x.id===id)].has(m.rows.indexOf(n))));
 if(e.sameColumn!==undefined)check("sameColumn",p[1]?.same===e.sameColumn);
 if(e.layoverMinutes!==undefined)check("layover",api.minutes(t[1].stops[0].time)-api.minutes(t[0].stops.at(-1).arrival??t[0].stops.at(-1).time)===e.layoverMinutes);
 if(e.displayTimes)check("displayTimes",eq(t.flatMap(x=>x.stops.map(s=>api.displayTime(s.time))),e.displayTimes));
 if(e.unknownVisible)check("unknown",m.maps.some(x=>[...x.values()].some(s=>s.time===null)));
 if(e.noInventedConnection)check("noConnection",t[0].stops.at(-1).name!==t[1].stops[0].name&&!p.some(x=>x.connected));
 if(e.arrival)check("arrivalDeparture",t.some(x=>x.stops.some(s=>s.arrival===e.arrival&&s.time===e.departure)));
 if(id==="M04")check("monotonic",m.paths.every(x=>x.every((v,i)=>!i||(v.row-x[i-1].row)*Math.sign(x.at(-1).row-x[0].row)>0)));
 if(e.breakMinutes!==undefined)check("breakMinutes",api.ranges(t,"break").intervals.reduce((n,[a,b])=>n+b-a,0)===e.breakMinutes);
 if(e.ownIntervals!==undefined)check("ownIntervals",api.ranges(t,"duty").intervals.length===e.ownIntervals);
 if(e.ownRows){const own=api.ownOccurrences(t);check("ownRows",eq(m.rows.filter((_,i)=>m.maps.some(x=>own.has(x.get(i)))),e.ownRows))}
 if(e.transferIntervals!==undefined)check("transferIntervals",api.records(t).filter(r=>r.complete&&r.kind==="transfer").length===e.transferIntervals);
 if(e.priority){const stops=t.flatMap(x=>x.stops),color=api.makeRailColor(api.records(t),new Map(stops.map((s,i)=>[s,i])),false);check("priority",color(stops[1],stops[2])==="#f97316"&&color(stops[0],stops[1])==="#eab308")}
 results.push({id,checks,untested:[]});
 }return results;
};
const results=run(fs.readFileSync(new URL('../index.html',import.meta.url),'utf8'),JSON.parse(fs.readFileSync(new URL('./e7-fixtures.json',import.meta.url),'utf8')));
for(const r of results) console.log(r.id,r.checks.every(c=>c.ok)?'PASS':'FAIL',r.checks.filter(c=>!c.ok),r.untested.length?'UNTESTED '+r.untested.join(','):'');
if(results.some(r=>r.checks.some(c=>!c.ok)))process.exitCode=1;
