import {stopKey} from './model.js';
export const PREFS_KEY='vozaky.story.stops.v1';
export function decodePreferences(value){
 const result=new Map();
 if(!Array.isArray(value))return result;
 for(const entry of value){
  if(!Array.isArray(entry)||typeof entry[0]!=='string'||!Array.isArray(entry[1]))continue;
  const line=new Map();
  for(const stop of entry[1])if(Array.isArray(stop)&&typeof stop[0]==='string'&&['show','hide'].includes(stop[1]))line.set(stopKey(stop[0]),stop[1]);
  if(line.size)result.set(entry[0],line);
 }
 return result;
}
export function encodePreferences(prefs){return [...prefs].map(([line,stops])=>[line,[...stops]])}
export function choose(prefs,line,name,value){
 const key=stopKey(name);if(!['auto','show','hide'].includes(value))return;
 let group=prefs.get(line);if(!group){group=new Map();prefs.set(line,group)}
 if(value==='auto')group.delete(key);else group.set(key,value);
 if(!group.size)prefs.delete(line);
}
export function stopCatalog(model){
 const lines=new Map();
 for(const seg of model?.segments??[])for(const t of seg.trips)for(const s of t.stops){
  if(!lines.has(t.line))lines.set(t.line,new Map());
  const stops=lines.get(t.line),key=stopKey(s.name);
  if(!stops.has(key))stops.set(key,{name:s.name,key,essential:false,count:0,optional:0});
  const entry=stops.get(key);entry.count++;entry.optional+=s.essential?0:1;entry.essential||=s.essential;
 }
 return [...lines].map(([line,stops])=>({line,stops:[...stops.values()].sort((a,b)=>a.name.localeCompare(b.name,'cs'))}));
}
