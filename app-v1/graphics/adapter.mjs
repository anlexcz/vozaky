import {buildModel, validate} from './model.js';

const clock = value => typeof value === 'string' && /^\d{2}:[0-5]\d$/.test(value);
const positive = value => Number.isInteger(value) && value > 0;
const allowed = new Set(['duty_start','duty_end','break_start','break_end','departure_start','departure_end','return_start','return_end','transfer_start','transfer_end','chain']);

// Input must already have passed server validation and administrator authorization.
// Explicit allowlist: no mileage, notes, visibility or other private metadata.
export function adaptCirculation(data) {
  if (!data || data.version !== '1.0' || !positive(data.order) ||
      typeof data.date !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(data.date) ||
      !Array.isArray(data.lines) || !Array.isArray(data.trips) || !data.trips.length)
    throw Error('Neplatný vozák 1.0.');
  let operation=null;
  const trips = data.trips.map(t => {
    if (!positive(t.id) || !positive(t.line) || !data.lines.includes(t.line) ||
        !Array.isArray(t.stops) || !t.stops.length) throw Error('Neplatný spoj.');
    return {id:t.id,line:t.line,order:data.order,stops:t.stops.map(s => {
      if (typeof s.name !== 'string' || !s.name.trim() || (s.time !== undefined && !clock(s.time)) ||
          (s.arrival !== undefined && !clock(s.arrival))) throw Error('Neplatná zastávka.');
      const events = s.events === undefined ? [] : s.events;
      if (!Array.isArray(events) || events.some(e => !allowed.has(e)) ||
          new Set(events).size !== events.length) throw Error('Neplatné události.');
      const incoming=operation;
      for(const type of ['departure','return','transfer'])if(events.includes(type+'_end'))operation=null;
      for(const type of ['departure','return','transfer'])if(events.includes(type+'_start'))operation=type;
      if(s.time===undefined && !incoming && !operation)throw Error('Pravidelná zastávka bez času.');
      const out = {name:s.name,time:s.time??null,events:[...events]};
      if (s.arrival !== undefined) out.arrival = s.arrival;
      for (const key of ['duty','break']) {
        const marks = ['start','end'].filter(m => events.includes(key+'_'+m));
        if (marks.length === 1) out[key] = marks[0];
      }
      return out;
    })};
  });
  return validate({version:1,date:data.date,trips});
}

// Current contract projection; server authorization remains mandatory.
export function buildCirculationModel(data, options) {
  return buildModel(adaptCirculation(data), options);
}
