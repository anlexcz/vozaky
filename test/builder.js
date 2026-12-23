'use strict';
const $=id=>document.getElementById(id);
const number=v=>v===null||v===undefined||String(v).trim()===''?null:Number.isFinite(Number(v))&&Number(v)>=0?Number(v):null;
const round=v=>Math.round(v*1000)/1000;
const clock=(v,offset=0)=>{
 if(v===null||v===undefined||v==='')return null;
 let m;
 if(typeof v==='number'){if(!Number.isFinite(v)||v<0)return null;m=Math.floor(v/60);}
 else {const s=String(v).trim(),a=s.match(/^(\d{1,3}):(\d{2})(?::\d{2}(?:\.\d+)?)?$/);if(!a||Number(a[2])>59)return null;m=Number(a[1])*60+Number(a[2]);}
 m+=offset*1440;return String(Math.floor(m/60)).padStart(2,'0')+':'+String(m%60).padStart(2,'0');
};
const minutes=v=>{const c=clock(v);return c===null?null:Number(c.split(':')[0])*60+Number(c.split(':')[1])};
const wall=v=>{const n=minutes(v);return n===null?null:clock((n%1440)*60)};
const types={regular:'Pravidelný spoj',pull_out:'Výjezd',pull_in:'Zátah',transfer:'Manipulační jízda',loop:'Smyčka'};
const emptyStop=(name='',time=null,km=null)=>({name,time,arrival:null,km});
function normalize(entry){
 const p=entry.response?.data??entry.response;
 const arr=p?.stop_times;
 if(!Array.isArray(arr)||!arr.length)throw Error('Chybí stop_times: '+entry.id);
 const offset=entry.day_offset??0;
 const ordered=arr.map((s,i)=>({s,i})).sort((a,b)=>(number(a.s.stop_sequence)??a.i)-(number(b.s.stop_sequence)??b.i));
 // PID feeds use km, while an API may expose metres. For trams infer from
 // positive interstop increments, or honour an explicit unit in the recipe.
 const deltas=ordered.map(({s},i)=>i?number(s.shape_dist_traveled)-number(ordered[i-1].s.shape_dist_traveled):0).filter(v=>v>0).sort((a,b)=>a-b);
 const unit=entry.distance_unit==='m'||entry.distance_unit==='km'?entry.distance_unit:(deltas.length&&deltas[Math.floor(deltas.length/2)]>20?'m':'km');
 const divisor=unit==='m'?1000:1;
 let prev=null;
 const stops=ordered.map(({s},i)=>{
  const raw=s.stop??s.stops??{},obj=Array.isArray(raw)?raw[0]??{}:raw, props=obj.properties??obj;
  const name=s.stop_name??props.stop_name??props.name??s.name??'';
  const d=number(s.shape_dist_traveled),km=i===0?0:d!==null&&prev!==null&&d>=prev?round((d-prev)/divisor):null;prev=d;
  return {name:String(name),time:clock(s.departure_time??s.arrival_time,offset),arrival:clock(s.arrival_time,offset),km,stop_id:s.stop_id??props.stop_id??props.id,sequence:s.stop_sequence??i+1,platform:props.platform_code??s.platform_code??''};
 });
 const route0=Array.isArray(p.route)?p.route[0]:p.route; const route=route0?.properties??route0??{};
 return {id:entry.id,line:String(entry.line??route.route_short_name??route.short_name??p.route_short_name??''),order:String(entry.order??''),kind:'regular',stops,continuation:null,distance_unit:unit};
}
function buildProject(backup){
 const r=backup.recipe,errors=[],trips=[];
 for(const e of backup.entries){if(e.error){errors.push(e.id+': '+e.error);continue}try{trips.push(normalize({...e,distance_unit:e.distance_unit??r.distance_unit}))}catch(err){errors.push(err.message)}}
 const project={format:'vozaky-builder-v1',date:r.date,label:String(r.label??''),order:String(r.order??''),depot:String(r.depot??'KO'),coverage:r.coverage==='full'?'full':'partial',trips,errors,backup};
 for(const t of trips)if(!t.order)t.order=project.order;
 for(const [key,mark] of [['duty','duty'],['breaks','break']]){
  for(const span of Array.isArray(r[key])?r[key]:[]){
   for(const [end,flag] of [['from','start'],['to','end']]){
    const ref=span[end],t=trips.find(x=>x.id===ref?.trip),s=t?.stops.find(x=>String(x.sequence)===String(ref?.stop_sequence));
    if(s&&!s[mark])s[mark]=flag;else errors.push('Nešlo přiřadit '+key+' '+end+': '+JSON.stringify(ref));
   }
  }
 }
 return project;
}
function analyze(p){
 const errors=[],warnings=[],rows=[],edges=[],duties=[],breaks=[];
 let openD=null,openB=null,prevTime=null,prevRow=null;
 if(!p.trips.length)errors.push('Chybí spoje.');
 if(!/^\d{4}-\d{2}-\d{2}$/.test(p.date)||Number.isNaN(Date.parse(p.date)))errors.push('Neplatné datum.');
 if(!p.label.trim())errors.push('Doplň označení vozáku.');
 for(const t of p.trips){
  if(!t.line.trim()||!t.order.trim())errors.push(t.id+': doplň linku a pořadí.');
  if(!t.stops.length)errors.push(t.id+': chybí zastávky.');
  for(let i=0;i<t.stops.length;i++){
   const s=t.stops[i],a=minutes(s.arrival??s.time),d=minutes(s.time??s.arrival),row={t,s,i,index:rows.length,a,d};
   if(!s.name.trim())errors.push(t.id+': chybí název zastávky '+(i+1));
   if(a!==null&&d!==null&&d<a)errors.push(t.id+': odjezd před příjezdem – '+s.name);
   if(a!==null&&prevTime!==null&&a<prevTime)errors.push(t.id+': čas jde zpět – '+s.name+' (po půlnoci používej 24:xx).');
   if(d!==null)prevTime=d;
   if(i===0&&prevRow&&prevRow.s.name!==s.name)warnings.push('Mezi '+prevRow.s.name+' a '+s.name+' zkontroluj návaznost / přejezd.');
   if(s.duty==='start'){if(openD)errors.push('Dvojitý začátek výkonu.');else openD=row;}
   if(s.duty==='end'){if(!openD)errors.push('Konec výkonu bez začátku.');else {duties.push([openD,row]);openD=null;}}
   if(s.break==='start'){if(openB)errors.push('Dvojitý začátek BP.');else openB=row;}
   if(s.break==='end'){if(!openB)errors.push('Konec BP bez začátku.');else {breaks.push([openB,row]);openB=null;}}
   if(i>0)edges.push({from:prevRow,to:row,km:number(s.km)});
   rows.push(row);prevRow=row;
  }
 }
 if(openD)errors.push('Chybí konec výkonu.');if(openB)errors.push('Chybí konec BP.');
 for(const [a,b] of duties)if(a.d===null||b.a===null||a.d>=b.a)errors.push('Neplatný čas výkonu.');
 for(const [a,b] of breaks){
  if(a.a===null||b.d===null||a.a>=b.d)errors.push('Neplatný čas BP.');
  if(!duties.some(([x,y])=>x.index<=a.index&&y.index>=b.index&&x.d!==null&&a.a>=x.d&&y.a!==null&&b.d<=y.a))errors.push('BP není uvnitř označeného výkonu.');
 }
 const active=e=>duties.some(([a,b])=>e.from.index>=a.index&&e.to.index<=b.index)&&!breaks.some(([a,b])=>e.from.index>=a.index&&e.to.index<=b.index);
 const own=edges.filter(active),total=edges.reduce((s,e)=>s+(e.km??0),0),personal=own.reduce((s,e)=>s+(e.km??0),0);
 const missing=edges.filter(e=>e.km===null).length,ownMissing=own.filter(e=>e.km===null).length;
 if(missing)warnings.push(missing+' úseků nemá vzdálenost; součet je neúplný.');
 if(!duties.length)warnings.push('Osobní výkon není vyznačen; TramStats zatím nelze exportovat.');
 return {errors,warnings,rows,edges,duties,breaks,own,total:round(total),personal:round(personal),missing,ownMissing};
}
function vozaky(p){
 return {version:1,date:p.date,label:p.label,coverage:p.coverage,source:{type:'Golemio',reference:p.date},trips:p.trips.map(t=>{
  const stops=t.stops.map(s=>{const o={name:s.name,time:s.time??null};if(s.arrival!==null&&s.arrival!==undefined&&s.arrival!==s.time)o.arrival=s.arrival;for(const k of ['stop_id','duty','break','transfer','section','diversion','disruption'])if(s[k]!==undefined&&s[k]!==null&&s[k]!=='')o[k]=s[k];return o});
  if(t.kind==='pull_out')stops.at(-1).section='pull_out';
  if(t.kind==='pull_in')stops[0].section='pull_in';
  if(['transfer','loop'].includes(t.kind)&&stops.length>1){stops[0].transfer='start';stops.at(-1).transfer='end'}
  const o={id:t.id,line:t.line,order:t.order,stops};if(t.continuation!==null&&t.continuation!==undefined)o.continuation=t.continuation;return o;
 })};
}
function tramstats(p,a){
 // Split personal performance at relief breaks and changes of order; group consecutive line codes.
 const parts=[];
 for(const [start,end] of a.duties){
  const rests=a.breaks.filter(([x,y])=>x.index>=start.index&&y.index<=end.index);
  let cursor=start;
  const ranges=[];
  for(const [x,y] of rests){if(cursor.index<x.index)ranges.push([cursor,x]);cursor=y;}
  if(cursor.index<end.index)ranges.push([cursor,end]);
  for(const [x,y] of ranges){
   const es=a.own.filter(e=>e.from.index>=x.index&&e.to.index<=y.index);
   let segment=[];
   const flush=()=>{if(!segment.length)return;const first=segment[0],last=segment.at(-1),lines=[],kms=[];let unknown=false;
    for(const e of segment){const code=e.to.t.line;if(lines.at(-1)!==code){lines.push(code);kms.push(0)}if(e.km===null)unknown=true;else kms[kms.length-1]+=e.km;}
    const from=first.from===es[0].from?x.s.time??x.s.arrival:first.from.s.time??first.from.s.arrival;
    const to=last.to===es.at(-1).to?y.s.arrival??y.s.time:last.to.s.arrival??last.to.s.time;
    if(wall(from)===null||wall(to)===null)throw Error('Neznámý čas části směny.');
    if(lines.length>20)throw Error('Více než 20 změn linky v jedné části; rozděl výkon.');
    parts.push({course:null,lines,order:first.to.t.order,vehicles:[],from:wall(from),to:wall(to),km:unknown?null:kms.map(n=>round(n).toFixed(3)).join('+'),note:null});segment=[];
   };
   for(const e of es){if(segment.length&&segment.at(-1).to.t.order!==e.to.t.order)flush();segment.push(e)}flush();
  }
 }
 if(!parts.length)throw Error('Osobní výkon neobsahuje žádný jízdní úsek.');
 return {version:1,shifts:[{date:p.date,depot:p.depot||null,note:null,parts,breaks:a.breaks.map(([x,y])=>({from:wall(x.s.arrival??x.s.time),to:wall(y.s.time??y.s.arrival),from_place:x.s.name,to_place:y.s.name,note:null}))}]};
}
if(typeof module!=='undefined')module.exports={clock,normalize,buildProject,analyze,vozaky,tramstats};
