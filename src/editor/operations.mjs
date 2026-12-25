import {parseTime,formatTime} from '../core/time.mjs';
import {createCirculation,createTrip,createStop,distance} from '../core/model.mjs';
export function nextId(items,prefix){let n=1;const ids=new Set(items.map(x=>x.id));while(ids.has(prefix+n))n++;return prefix+n}
export function addCirculation(p){p.circulations.push(createCirculation(nextId(p.circulations,'c')))}
export function addTrip(c){c.trips.push(createTrip({id:nextId(c.trips,'t')}))}
export function addStop(c,t){t.stops.push(createStop({id:nextId(c.trips.flatMap(x=>x.stops),'s')}));prune(c)}
export function removeStop(c,t,id){const index=t.stops.findIndex(s=>s.id===id);if(index<0)return;if(t.stops[index+1])t.stops[index+1].distance=null;t.stops=t.stops.filter(s=>s.id!==id);for(const k of ['connections','duties','breaks','sections'])c[k]=(c[k]??[]).filter(x=>x.from!==id&&x.to!==id);if(t.stops.length)t.stops[0].distance=null;prune(c)}
export function removeTrip(c,id){const t=c.trips.find(x=>x.id===id);if(!t)return;for(const s of [...t.stops])removeStop(c,t,s.id);c.trips=c.trips.filter(x=>x.id!==id);prune(c)}
export function setMeters(s,value){if(value.trim()===''){s.distance=null;return}const n=Number(value.replace(',','.'));s.distance=distance(n,'manual',null,false)}

const clone=x=>JSON.parse(JSON.stringify(x));
function prune(c){const pairs=new Set();for(let i=1;i<c.trips.length;i++){const a=c.trips[i-1].stops.at(-1),b=c.trips[i].stops[0];if(a&&b)pairs.add(JSON.stringify([a.id,b.id]))}c.connections=c.connections.filter(x=>pairs.has(JSON.stringify([x.from,x.to])))}
export function moveTrip(c,i,delta){const j=i+delta;if(j<0||j>=c.trips.length)return;[c.trips[i],c.trips[j]]=[c.trips[j],c.trips[i]];prune(c)}
export function moveStop(c,t,i,delta){const j=i+delta;if(j<0||j>=t.stops.length)return;const previous=new Map(t.stops.map((s,k)=>[s.id,t.stops[k-1]?.id]));[t.stops[i],t.stops[j]]=[t.stops[j],t.stops[i]];t.stops.forEach((s,k)=>{if(!k||previous.get(s.id)!==t.stops[k-1]?.id)s.distance=null});prune(c)}
export function duplicateTrip(c,i){const t=clone(c.trips[i]);t.id=nextId(c.trips,'t');delete t.original;const used=c.trips.flatMap(x=>x.stops);for(const s of t.stops){s.id=nextId(used,'s');used.push(s);delete s.original}safelyInsert(c,i,t)}
function safelyInsert(c,i,t){c.trips.splice(i+1,0,t);prune(c)}
export function duplicateStop(c,t,i){const s=clone(t.stops[i]);s.id=nextId(c.trips.flatMap(x=>x.stops),'s');s.distance=null;delete s.original;t.stops.splice(i+1,0,s);if(t.stops[i+2])t.stops[i+2].distance=null;prune(c)}
export function shiftTimes(stops,delta){if(!Number.isSafeInteger(delta))throw Error('Posun musí být celé minuty');const updates=[];for(const s of stops)for(const k of ['arrival','departure'])if(s[k]!=null){const m=parseTime(s[k]);if(m===null)throw Error('Neplatný čas');updates.push([s,k,formatTime(m+delta)])}for(const [s,k,v] of updates)s[k]=v}
export function renameStop(c,t,i,name){const s=t.stops[i];if(s.name===name)return;s.name=name;s.stop_id=null;s.distance=null;if(t.stops[i+1])t.stops[i+1].distance=null;for(const x of c.connections)if(x.from===s.id||x.to===s.id)x.distance=null}
