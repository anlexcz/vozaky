// JSON v1 is read-only. Section boundaries are identified by occurrence, not stop name.
export const HANDOFF='vozaky.story.handoff.v1';
const clock=v=>typeof v==='string'&&/^\d{1,3}:[0-5]\d$/.test(v);
export const minute=v=>clock(v)?Number(v.split(':')[0])*60+Number(v.split(':')[1]):null;
export function displayTime(v){const n=minute(v);return n===null?'—':String(Math.floor(n/60)%24).padStart(2,'0')+':'+String(n%60).padStart(2,'0')}
export const timeRange=(a,b)=>a===b||b==null?displayTime(a):a==null?displayTime(b):displayTime(a)+'–'+displayTime(b);
export function validate(data){
 if(!data||data.version!==1||!Array.isArray(data.trips))throw Error('Očekáván JSON vozáku verze 1.');
 for(const t of data.trips){
  if(!t||!Array.isArray(t.stops))throw Error('Neplatný spoj.');
  for(const s of t.stops){
   if(!s||typeof s.name!=='string'||!(s.time===null||clock(s.time))||s.arrival!==undefined&&!clock(s.arrival))throw Error('Neplatná zastávka nebo čas.');
   for(const k of ['duty','break'])if(s[k]!==undefined&&!['start','end'].includes(s[k]))throw Error('Neplatná značka '+k);
  }
 }
 return data;
}
function intervals(flat,key,warnings){
 const result=[];let start=null,marked=false;
 for(const r of flat){const marks=r.stop.events ? (key==='duty'?['end','start']:['start','end']).filter(x=>r.stop.events.includes(key+'_'+x)) : [r.stop[key]].filter(Boolean);for(const mark of marks){marked=true;
  const label=key==='break'?'BP':'osobní výkon';
  if(mark==='start'){if(start){warnings.push('Opakovaný začátek: '+label);continue}start=r;}
  else if(!start)warnings.push('Konec bez začátku: '+label);
  else{
   const a=key==='break'?(start.stop.arrival??start.stop.time):start.stop.time;
   const b=key==='break'?r.stop.time:(r.stop.arrival??r.stop.time);
   if(minute(a)!==null&&minute(b)!==null&&minute(b)<minute(a))warnings.push('Neplatné časy: '+label);
   else result.push({start:start.index,end:r.index,from:a,to:b,minutes:minute(a)===null||minute(b)===null?null:minute(b)-minute(a)});
   start=null;
  }
 }
 }
 if(start)warnings.push('Chybí konec: '+(key==='break'?'BP':'osobní výkon'));
 return {result,marked};
}
const canonical=s=>s.name.trim().toLocaleLowerCase('cs');
export const stopKey=name=>name.trim().toLocaleLowerCase('cs');
export function buildModel(data,{own=true,bp=true,stopPreferences=new Map()}={}){
 validate(data);
 const flat=[],warnings=[],trips=data.trips.map((t,ti)=>({...t,ref:ti,stops:t.stops.map((stop,si)=>{const r={stop,ti,si,index:flat.length};flat.push(r);return r})}));
 let operation=null;
 for(const r of flat){
  r.incomingOperation=operation;
  const events=r.stop.events??[];
  for(const type of ['departure','return','transfer'])if(events.includes(type+'_end'))operation=null;
  for(const type of ['departure','return','transfer'])if(events.includes(type+'_start'))operation=type;
  r.outgoingOperation=operation;
 }
 const duty=intervals(flat,'duty',warnings),breaks=intervals(flat,'break',warnings);
 // No duty markers is the v1 whole-file fallback. Invalid/incomplete ones are not silently published as all duty.
 const invalidDuty=duty.marked&&(!duty.result.length||warnings.some(w=>w.includes('osobní výkon')));
 const scope=own&&duty.marked&&!invalidDuty;
 if(own&&invalidDuty)warnings.push('Osobní výkon není jednoznačný. Oprav značky nebo vědomě vypni filtr.');
 if(own&&!duty.marked)warnings.push('Vozák nemá značky osobního výkonu; zobrazuje se celý dostupný rozsah.');
 const included=r=>!own||!duty.marked||scope&&duty.result.some(d=>r.index>=d.start&&r.index<=d.end);
 const selected=trips.map(t=>({...t,stops:t.stops.filter(included)})).filter(t=>t.stops.length);
 const rows=[],segments=[],lines=[],orders=new Map(),shown=selected.flatMap(t=>t.stops);
 const first=shown[0],last=shown.at(-1);
 const operationalLabels={departure_start:'Výjezd',departure_end:'Konec výjezdu',return_start:'Zátah',return_end:'Konec zátahu',transfer_start:'Přejezd',transfer_end:'Konec přejezdu',chain:'Řetězení'};
 const markerIndices=new Set([...duty.result.flatMap(d=>[d.start,d.end]),...(bp?breaks.result.flatMap(d=>[d.start,d.end]):[])]);
 let previous=null,segment=null;
 const append=row=>{rows.push(row);segment.rows.push(row)};
 for(const t of selected){
  const line=String(t.line??'').trim(),order=String(t.order??'').trim();
  if(line&&!lines.includes(line))lines.push(line);if(line&&order){if(!orders.has(line))orders.set(line,new Set());orders.get(line).add(order)}
  const start=t.stops[0],end=t.stops.at(-1),startTime=start.stop.time,prevTime=previous?.stop.arrival??previous?.stop.time;
  const gap=minute(startTime)!==null&&minute(prevTime)!==null?minute(startTime)-minute(prevTime):null;
  const sameDuty=!scope||duty.result.some(d=>previous?.index>=d.start&&start.index<=d.end);
  const split=!!previous&&(!sameDuty||gap!==null&&gap>=120||t.continuation===false);
  const change=!!previous&&previous.line!==line;
  if(!segment||split||change){
   segment={line,trips:[],rows:[],prefix:[],tableAllowed:true};segments.push(segment);
   if(split){const row={kind:'gap',label:gap!==null&&gap>=120?String(gap)+' min':''};segment.prefix.push(row);rows.push(row)}
   if(change){const row={kind:'change',label:[previous.line,line].filter(Boolean).join(' → ')};segment.prefix.push(row);rows.push(row)}
  }
  const trip={line,order,ref:t.ref,stops:[]};segment.trips.push(trip);
  for(const r of t.stops){
   const s=r.stop,terminal=r===start||r===end,marked=markerIndices.has(r.index)||!!s.events?.length,isImportant=terminal||marked||r===first||r===last||s.arrival!=null&&s.arrival!==s.time;
   const prior=t.stops[t.stops.indexOf(r)-1];
   if(prior&&scope&&!duty.result.some(d=>prior.index>=d.start&&r.index<=d.end)){append({kind:'gap',label:''});segment.tableAllowed=false;}

   const bpMark=bp&&breaks.result.some(d=>d.start===r.index||d.end===r.index)?s.break:null;
   const bpActive=bp&&breaks.result.some(d=>r.index>=d.start&&r.index<=d.end);
   const choice=stopPreferences.get(line)?.get(stopKey(s.name))??'auto';
   const events=s.events??[];
   const operational=events.filter(e=>operationalLabels[e]);
   if(operational.length||r.incomingOperation||r.outgoingOperation)segment.tableAllowed=false;
   const item={events:[...events],kind:'stop',name:s.name,arrival:s.arrival??s.time,departure:s.time,index:r.index,line,terminal,essential:isImportant,required:isImportant||choice==='show',hidden:!isImportant&&choice==='hide',choice,mark:s.duty??(events.includes('duty_end')?'end':events.includes('duty_start')?'start':null),bpMark:bpMark??(bp&&events.includes('break_start')?'start':bp&&events.includes('break_end')?'end':null),bpActive,section:r.incomingOperation??r.outgoingOperation??s.section??null};
   trip.stops.push({...item});
   const prev=rows.at(-1);
   // Merge a linked arrival/departure ONLY at a shared stop, without erasing any boundary.
   if(r===start&&previous&&prev?.kind==='stop'&&!split&&gap!==null&&gap>=0&&canonical(previous.stop)===canonical(s)&&previous.index+1===r.index&&!markerIndices.has(previous.index)&&!previous.stop.events?.length&&!marked&&!s.duty&&!previous.stop.duty&&previous.line===line){
    prev.departure=s.time;prev.required=true;prev.essential=true;prev.hidden=false;prev.terminal=true;
   }else append(item);
   for(const e of operational)append({kind:'change',label:operationalLabels[e],event:e,index:r.index});
   if(bp)for(const d of breaks.result.filter(d=>d.start===r.index&&shown.some(x=>x.index===d.end)))append({kind:'break',label:d.minutes===null?'BP':'BP · '+d.minutes+' min',from:d.from,to:d.to,start:d.start,end:d.end});
  }
  previous={...end,line};
 }
 for(const seg of segments){const indices=new Set(seg.trips.flatMap(t=>t.stops.map(r=>r.index)));if(bp&&breaks.result.some(d=>indices.has(d.start)!==indices.has(d.end)))seg.tableAllowed=false;}
 return {rows,segments,lines,orders:[...orders].map(([l,o])=>[l,[...o]]),date:data.date??'',label:data.label??'',from:first?.stop.time??null,to:last?(last.stop.arrival??last.stop.time):null,warnings,invalidDuty:own&&invalidDuty,trips:selected.length};
}
// Presentation-only projection: preserve actual arrival at the end of a trip
// or duty and at a BP start. A merged turn in the timeline uses its departure.
export function departureOnly(model){
 const ends=new Map(model.segments.flatMap(seg=>seg.trips.map(t=>{const r=t.stops.at(-1);return [r.index,r.departure]})));
 const row=(r,tripEnd=false)=>{
  if(r.kind!=='stop')return r;
  const time=(r.mark==='end'||r.bpMark==='start'||tripEnd)?r.arrival??r.departure:r.departure??r.arrival;
  return {...r,arrival:time,departure:time};
 };
 const timeline=r=>row(r,ends.has(r.index)&&ends.get(r.index)===r.departure);
 return {...model,rows:model.rows.map(timeline),segments:model.segments.map(seg=>({...seg,rows:seg.rows.map(timeline),trips:seg.trips.map(t=>({...t,stops:t.stops.map((r,i)=>row(r,i===t.stops.length-1))}))}))};
}
export function abbreviate(s){
 const replacements=[['nádraží','nád.'],['náměstí','nám.'],['sídliště','síd.'],['vozovna','voz.'],['nábřeží','nábř.'],['kapitána','kpt.'],['nákladové','nákl.']];
 for(const [word,short] of replacements){
  const re=new RegExp('(^|[^\\p{L}])('+word+')(?=$|[^\\p{L}])','giu');
  s=s.replace(re,(_,prefix,value)=>prefix+(value[0]===value[0].toLocaleUpperCase('cs')?short[0].toLocaleUpperCase('cs')+short.slice(1):short));
 }
 return s;
}
