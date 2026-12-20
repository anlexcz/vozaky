// The table is a projection of actual trip occurrences, never an inferred timetable.
const nameKey=s=>s.name.trim().toLocaleLowerCase('cs');
// Prefer plausible transfer points, but never let a name heuristic replace
// route coverage. No GTFS transfer metadata is available in the input schema.
export function hubWeight(r){
 const n=nameKey(r);
 if(/^(anděl|palmovka|kobylisy|lazarská|národní divadlo|staroměstská|želivského|flora|i\. p\. pavlova|strossmayerovo náměstí|karlovo náměstí|náměstí míru|výtoň|dvorce|ke stírce)$/.test(n)||/^nádraží(?:\s|$)/.test(n))return 1.65;
 if(/nádraží|náměstí|divadlo|nábřeží|vozovna|poliklinika|výstaviště/.test(n))return 1.25;
 return 1;
}
export const isHub=s=>hubWeight(s)>1;
export const emphasizedStop=r=>!!(r?.terminal||r?.mark);
export const emphasizedRow=r=>r.cells.some(emphasizedStop);

// Start with all mandatory rows, then pay the actual row height for the best
// still-uncovered portion of each route. Position is the full (unfiltered)
// stop axis, not the ordinal of already chosen hubs.
export function selectDistributedRows(panels,budget){
 const states=panels.map(p=>{
  const rows=p.rows.map((r,i)=>({r,pos:r.position??i,i,cost:p.cost(r)}));
  const keep=new Set(rows.filter(x=>x.r.kind&&x.r.kind!=='stop'||x.r.required));
  return {...p,rows,keep,span:Math.max(1,(rows.at(-1)?.pos??0)-(rows[0]?.pos??0))};
 });
 let used=states.reduce((n,p)=>n+[...p.keep].reduce((a,x)=>a+x.cost,0),0);
 if(used>budget)return null;
 const chosenNames=new Set();
 const key=(p,r)=>p.line+'\u0000'+nameKey(r);
 for(const p of states)for(const x of p.keep)if(x.r.name)chosenNames.add(key(p,x.r));
 while(true){
  let best=null;
  for(const p of states){
   const anchors=[...p.keep].filter(x=>x.r.name);
   for(const x of p.rows){
    if(p.keep.has(x)||used+x.cost>budget||!x.r.name||x.r.hidden)continue;
    const distance=anchors.length?Math.min(...anchors.map(a=>Math.abs(a.pos-x.pos))):p.span;
    const coverage=x.r.cells?x.r.cells.filter(Boolean).length/x.r.cells.length:1;
    const consistent=chosenNames.has(key(p,x.r))?1.12:1;
    const score=(distance/p.span)*hubWeight(x.r)*(0.65+.35*coverage)*consistent/x.cost;
    if(!best||score>best.score)best={p,x,score};
   }
  }
  if(!best)break;
  best.p.keep.add(best.x);chosenNames.add(key(best.p,best.x.r));used+=best.x.cost;
 }
 return states.map(p=>p.rows.filter(x=>p.keep.has(x)).map(x=>x.r));
}
function keyed(stops){
 const counts=new Map();
 return stops.map(s=>{const key=nameKey(s),n=(counts.get(key)||0)+1;counts.set(key,n);return {...s,key:key+'\u0000'+n}});
}
function commonOrder(a,b){
 const pos=new Map(a.map((x,i)=>[x.key,i]));const p=b.flatMap(x=>pos.has(x.key)?[pos.get(x.key)]:[]);
 let forward=0,reverse=0;for(let i=0;i<p.length;i++)for(let j=i+1;j<p.length;j++)if(p[i]<p[j])forward++;else reverse++;
 return {shared:p.length,forward,reverse};
}
// Merge two ordered sequences, preserving both. Reject ambiguous crossing/loop ordering.
function mergeAxis(axis,stops,nearTail=false){
 const keys=new Set(axis.map(s=>s.key)),newKeys=new Set(stops.map(s=>s.key));
 const common=axis.filter(s=>newKeys.has(s.key)).map(s=>s.key);
 const byTrip=stops.filter(s=>keys.has(s.key)).map(s=>s.key);
 if(common.join('|')!==byTrip.join('|')||common.length<2)return null;
 const result=[];let i=0,j=0;
 for(const k of common){
  while(axis[i]?.key!==k)result.push(axis[i++]);
  while(stops[j]?.key!==k)result.push(stops[j++]);
  result.push(axis[i++]);j++;
 }
 if(nearTail)result.push(...stops.slice(j),...axis.slice(i));else result.push(...axis.slice(i),...stops.slice(j));return result;
}
function directionGroups(segment){
 const trips=segment.trips.map(t=>({...t,stops:keyed(t.stops)}));
 if(trips.length<3||!segment.tableAllowed)return null;
 // A short trip may begin at the second occurrence of a repeated stop. Without
 // an unambiguous context, a chronological view is safer than a guessed alignment.
 const repeats=new Set();
 for(const t of trips){const last=new Map();for(let i=0;i<t.stops.length;i++){const k=nameKey(t.stops[i]);if(last.has(k)){if(last.get(k)!==i-1)return null;repeats.add(k)}last.set(k,i)}}
 if(trips.some(t=>repeats.has(nameKey(t.stops[0]))||repeats.has(nameKey(t.stops.at(-1)))))return null;
 const longest=trips.reduce((a,b)=>a.stops.length>=b.stops.length?a:b);
 if(longest.stops.length<2)return null;
 const groups=[[],[]];
 for(const t of trips){
  const c=commonOrder(longest.stops,t.stops);
  if(c.shared<2||c.forward===c.reverse)return null;
  // Crossing routes are left to the chronological layout, not merged deceptively.
  if(Math.min(c.forward,c.reverse)>0)return null;
  groups[c.forward>c.reverse?0:1].push(t);
 }
 return groups.filter(g=>g.length).map(g=>{
  let axis=g.reduce((a,b)=>a.stops.length>=b.stops.length?a:b).stops;
  for(const t of g){axis=mergeAxis(axis,t.stops);if(!axis)return null}
  const lookups=g.map(t=>new Map(t.stops.map(x=>[x.key,x])));
  const rows=axis.map((s,position)=>{
   const cells=lookups.map(m=>m.get(s.key)??null);
   return {name:s.name,key:s.key,position,cells,required:cells.some(c=>c?.required),hub:isHub(s)};
  });
  const ends=new Map();for(const t of g){const end=t.stops.at(-1).name;ends.set(end,(ends.get(end)||0)+1)}
  const destination=[...ends].sort((a,b)=>b[1]-a[1])[0][0];
  return {destination,trips:g,rows};
 });
}
export function makeTables(segment,{maxColumns=5,density='hubs'}={}){
 const groups=directionGroups(segment);if(!groups||groups.some(g=>!g))return null;
 const tables=[];
 for(const g of groups){
  for(let i=0;i<g.trips.length;i+=maxColumns){
   const trips=g.trips.slice(i,i+maxColumns);
   const rows=g.rows.map(r=>({...r,cells:r.cells.slice(i,i+maxColumns)})).filter(r=>r.cells.some(Boolean)).map(r=>({...r,required:r.cells.some(c=>c?.required)}));
   const included=rows.filter(r=>r.required||r.cells.some(c=>c&&!c.hidden)&&(density==='all'||density==='hubs'&&r.hub));
   if(!included.length)return null;
   tables.push({destination:g.destination,trips,rows:included});
  }
 }
 return tables;
}
// A strict repeating A/B pattern can use two labelled tables without losing trip order.
// Do not regroup across a long gap, explicit discontinuity, or any marked BP.
function alternatingRun(segments,start){
 const a=segments[start]?.line,b=segments[start+1]?.line;
 if(!a||!b||a===b)return null;
 let end=start;
 while(end<segments.length){
  const seg=segments[end],expected=(end-start)%2===0?a:b;
  if(seg.line!==expected||!seg.tableAllowed||seg.trips.length!==1||seg.rows.some(r=>r.kind==='break'||r.bpMark)||end>start&&seg.prefix.some(r=>r.kind==='gap'))break;
  end++;
 }
 if(end-start<6)return null;
 return {end,lines:[a,b]};
}
export function planBlocks(model,mode='auto',density='hubs'){
 const out=[];
 if(mode==='arrows'){
  for(const seg of model.segments){
   const tables=makeArrowTables(seg,{density});
   if(!tables)out.push({kind:'timeline',line:seg.line,rows:[...seg.prefix,...seg.rows]});
   else{if(seg.prefix.length)out.push({kind:'transition',rows:seg.prefix});out.push({kind:'table',line:seg.line,tables,breaks:seg.rows.filter(r=>r.kind==='break'),showLine:model.lines.length>1&&!seg.prefix.some(r=>r.kind==='change')})}
  }
  return out;
 }
 for(let i=0;i<model.segments.length;){
  const seg=model.segments[i],run=mode!=='timeline'?alternatingRun(model.segments,i):null;
  if(run){
   const parts=model.segments.slice(i,run.end);
   const paired=run.lines.map(line=>({kind:'table',line,tables:makeTables({tableAllowed:true,trips:parts.filter(p=>p.line===line).flatMap(p=>p.trips)},{density}),breaks:[],showLine:true}));
   if(paired.every(b=>b.tables)){
    if(seg.prefix.length)out.push({kind:'transition',rows:seg.prefix});
    out.push(...paired);i=run.end;continue;
   }
  }
  const tables=mode!=='timeline'?makeTables(seg,{density}):null;
  if(!tables)out.push({kind:'timeline',line:seg.line,rows:[...seg.prefix,...seg.rows]});
  else{
   if(seg.prefix.length)out.push({kind:'transition',rows:seg.prefix});
   out.push({kind:'table',line:seg.line,tables,breaks:seg.rows.filter(r=>r.kind==='break'),showLine:model.lines.length>1});
  }
  i++;
 }
 return out;
}

// A shared geographical axis with columns in actual chronological order. Each
// column carries its own direction. Distinct or ambiguous loops fall back.
export function makeArrowTables(segment,{maxColumns=4,density='hubs'}={}){
 if(!segment.tableAllowed||segment.trips.length<2)return null;
 // Adjacent calls can share a stop name (different platforms). Determine the
 // direction on unique names first, then assign occurrence keys on the oriented
 // axis so the two actual timestamps remain separate.
 const trips=segment.trips.map(t=>({...t,stops:[...t.stops]})),repeats=new Set();
 const unique=stops=>keyed(stops.filter((r,i)=>i===0||nameKey(r)!==nameKey(stops[i-1])));
 for(const t of trips){
  if(t.stops.length<2)return null;
  const last=new Map();
  for(let i=0;i<t.stops.length;i++){const k=nameKey(t.stops[i]);if(last.has(k)){if(last.get(k)!==i-1)return null;repeats.add(k)}last.set(k,i)}
 }
 if(trips.some(t=>repeats.has(nameKey(t.stops[0]))||repeats.has(nameKey(t.stops.at(-1)))))return null;
 const longest=trips.reduce((a,b)=>a.stops.length>=b.stops.length?a:b);
 let axis=[...longest.stops];
 const representative=trips.find(t=>t.stops.length>=longest.stops.length*.6)??trips[0];
 const first=commonOrder(unique(axis),unique(representative.stops));
 if(first.shared<2||Math.min(first.forward,first.reverse)>0||first.forward===first.reverse)return null;
 if(first.reverse>first.forward)axis.reverse();
 axis=keyed(axis);
 for(const trip of trips){
  const c=commonOrder(unique(axis),unique(trip.stops));
  if(c.shared<2||c.forward===c.reverse||Math.min(c.forward,c.reverse)>0)return null;
  trip.direction=c.forward>c.reverse?'down':'up';
  const oriented=keyed(trip.direction==='down'?trip.stops:[...trip.stops].reverse());
  axis=mergeAxis(axis,oriented,trip.stops.length<longest.stops.length*.5);
  if(!axis)return null;
  trip.stops=trip.direction==='down'?oriented:[...oriented].reverse();
 }
 const tables=[];
 for(let i=0;i<trips.length;){
  const count=i===0&&trips.length>maxColumns&&trips[0].stops.length<longest.stops.length*.5&&maxColumns===4?3:maxColumns;
  const ts=trips.slice(i,i+count);i+=count;const lookups=ts.map(t=>new Map(t.stops.map(r=>[r.key,r])));
  const rows=axis.map((r,position)=>{const cells=lookups.map(m=>m.get(r.key)??null);return {name:r.name,key:r.key,position,cells,required:cells.some(c=>c?.required),hub:isHub(r)}})
   .filter(r=>r.cells.some(Boolean)&&(r.required||r.cells.some(c=>c&&!c.hidden)&&(density==='all'||density==='hubs'&&r.hub)));
  if(!rows.length)return null;
  tables.push({trips:ts,rows,axis:true});
 }
 return tables;
}
