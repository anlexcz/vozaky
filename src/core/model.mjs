export const FORMAT='vozaky-project-v2';
export const KINDS=Object.freeze(['regular','pull_out','pull_in','transfer','loop','depot']);
export const SOURCES=Object.freeze(['timetable','register','gtfs','manual','other']);
export function createProject({date='',label='',depot='KO',coverage='partial'}={}){return {format:FORMAT,date,label,depot,coverage,circulations:[]}}
export function createCirculation(id){return {id,trips:[],connections:[],duties:[],breaks:[]}}
export function createTrip({id,line='',order='',kind='regular',vehicles=[],stops=[]}={}){return {id,line,order,kind,vehicles:[...vehicles],stops:structuredClone(stops)}}
export function createStop({id,name='',stop_id=null,arrival=null,departure=null,distance=null}={}){return {id,name,stop_id,arrival,departure,distance}}
export function distance(meters,source,reference=null,verified=false){if(!Number.isFinite(meters)||meters<0||!SOURCES.includes(source))throw new TypeError('Neplatná vzdálenost nebo zdroj');return {meters,source,reference,verified:verified===true}}
