export function parseTime(value){if(typeof value!=='string'||!/^\d{2,3}:[0-5]\d$/.test(value))return null;const [h,m]=value.split(':').map(Number);return h*60+m}
export function formatTime(minutes){if(!Number.isSafeInteger(minutes)||minutes<0||minutes>=60000)throw new RangeError('Neplatný provozní čas');return String(Math.floor(minutes/60)).padStart(2,'0')+':'+String(minutes%60).padStart(2,'0')}
export function wallTime(minutes){return formatTime(minutes%1440)}
export function validDate(value){if(typeof value!=='string'||!/^\d{4}-\d{2}-\d{2}$/.test(value))return false;const d=new Date(value+'T00:00:00Z');return Number.isFinite(+d)&&d.toISOString().slice(0,10)===value}
