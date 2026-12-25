import {SOURCES} from './model.mjs';
export function validDistance(d){return d===null||!!d&&Number.isFinite(d.meters)&&d.meters>=0&&SOURCES.includes(d.source)&&typeof d.verified==='boolean'}
export function fromShape(previous,current,unit){if(!['m','km'].includes(unit))throw new TypeError('Jednotka musí být explicitní');if(!Number.isFinite(previous)||!Number.isFinite(current)||previous<0||current<previous)return null;return (current-previous)*(unit==='km'?1000:1)}
export function summarize(edges){let knownMeters=0,missing=0,unverified=0;for(const e of edges){if(!e.distance||!validDistance(e.distance)){missing++;continue}knownMeters+=e.distance.meters;if(!e.distance.verified)unverified++}return {knownMeters,missing,unverified,complete:missing===0,km:missing?null:knownMeters/1000}}
export function displayKm(meters){return meters===null?'—':(meters/1000).toFixed(3)}
