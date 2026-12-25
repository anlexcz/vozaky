import {createCirculation,createTrip,createStop,distance} from '../core/model.mjs';
export function nextId(items,prefix){let n=1;const ids=new Set(items.map(x=>x.id));while(ids.has(prefix+n))n++;return prefix+n}
export function addCirculation(p){p.circulations.push(createCirculation(nextId(p.circulations,'c')))}
export function addTrip(c){c.trips.push(createTrip({id:nextId(c.trips,'t')}))}
export function addStop(c,t){t.stops.push(createStop({id:nextId(c.trips.flatMap(x=>x.stops),'s')}))}
export function removeStop(c,t,id){t.stops=t.stops.filter(s=>s.id!==id);for(const k of ['connections','duties','breaks'])c[k]=c[k].filter(x=>x.from!==id&&x.to!==id);if(t.stops.length)t.stops[0].distance=null}
export function removeTrip(c,id){const t=c.trips.find(x=>x.id===id);if(!t)return;for(const s of [...t.stops])removeStop(c,t,s.id);c.trips=c.trips.filter(x=>x.id!==id)}
export function setMeters(s,value){if(value.trim()===''){s.distance=null;return}const n=Number(value.replace(',','.'));s.distance=distance(n,'manual',null,false)}
