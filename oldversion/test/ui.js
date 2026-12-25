let project=null,backup=null,busy=false;
const storage='vozaky.golemio.key',draft='vozaky.test.draft.v1';
const sleep=ms=>new Promise(r=>setTimeout(r,ms));
let lastRequest=0;
try{$('key').value=localStorage.getItem(storage)||'';$('restore').hidden=!localStorage.getItem(draft)}catch{}
$('save').onclick=()=>{try{localStorage.setItem(storage,$('key').value.trim());$('keyStatus').textContent='Klíč uložen lokálně.'}catch(e){show(e.message)}};
$('clear').onclick=()=>{try{localStorage.removeItem(storage);$('key').value='';$('keyStatus').textContent='Klíč odstraněn.'}catch(e){show(e.message)}};
function show(m){$('message').textContent=m}
function download(name,data,type='application/json'){const url=URL.createObjectURL(new Blob([type==='application/json'?JSON.stringify(data,null,2):data],{type}));const a=document.createElement('a');a.href=url;a.download=name;a.click();setTimeout(()=>URL.revokeObjectURL(url),2000)}
function basename(){return project.date.slice(2).replaceAll('-','')+'-'+(project.label||'vozak').replace(/[^\p{L}\p{N}_-]+/gu,'-')}
function persist(){try{localStorage.setItem(draft,JSON.stringify(project));$('draftStatus').textContent='Rozpracovaný vozák uložen v zařízení.';$('restore').hidden=false}catch{$('draftStatus').textContent='Lokální úložiště je plné; stáhni pracovní JSON.'}}
function parseRecipe(data){
 if(!/^\d{4}-\d{2}-\d{2}$/.test(data.date)||Number.isNaN(Date.parse(data.date)))throw Error('Zadej date YYYY-MM-DD.');
 if(!Array.isArray(data.trips)||!data.trips.length)throw Error('Chybí pole trips.');
 const entries=data.trips.map(x=>typeof x==='string'?{id:x}:x);
 if(entries.some(x=>!x||typeof x.id!=='string'||!x.id.trim()||!Number.isInteger(x.day_offset??0)||(x.day_offset??0)<0))throw Error('Neplatné ID nebo day_offset.');
 if(new Set(entries.map(x=>x.id)).size!==entries.length)throw Error('Duplicitní ID spojů.');
 return entries;
}
async function request(e,key,date,phase){
 const q=new URLSearchParams({includeStops:'true',includeStopTimes:'true',includeShapes:'true',includeRoute:'true',includeService:'true',date:e.service_date??date});
 for(let attempt=0;attempt<3;attempt++){
  const wait=Math.max(0,500-(Date.now()-lastRequest));if(wait)await sleep(wait);
  phase('Načítám '+e.id);lastRequest=Date.now();
  const r=await fetch('https://api.golemio.cz/v2/gtfs/trips/'+encodeURIComponent(e.id)+'?'+q,{headers:{'X-Access-Token':key,Accept:'application/json'},signal:AbortSignal.timeout(20000)});
  if(r.status===429&&attempt<2){const h=r.headers.get('Retry-After'),delay=Math.max(8000,h&&Number.isFinite(Number(h))?Number(h)*1000:h&&Number.isFinite(Date.parse(h))?Date.parse(h)-Date.now():8000);phase('Limit API – čekám '+Math.ceil(delay/1000)+' s');await sleep(delay);continue}
  if(!r.ok)throw Error('HTTP '+r.status);return r.json();
 }
}
function ready(b){backup=b;$('progressBox').hidden=false;$('status').textContent=b.entries.filter(e=>!e.error).length+' / '+b.entries.length+' spojů načteno';$('progress').max=b.entries.length;$('progress').value=b.entries.length;$('detail').textContent=b.entries.filter(e=>e.error).map(e=>e.id+': '+e.error).join(' · ')||'Dokončeno';$('actions').hidden=false;$('continue').disabled=!b.entries.some(e=>!e.error);$('raw').textContent=JSON.stringify(b,null,2)}
$('load').onclick=async()=>{
 if(busy)return;let recipe,entries;
 try{recipe=JSON.parse($('recipe').value);entries=parseRecipe(recipe);if(!$('key').value.trim())throw Error('Zadej API klíč.');if(project&&!confirm('Načíst nový vozák? Stávající rozpracovaný projekt zůstane do stisku Pokračovat.'))return}catch(e){show(e.message);return}
 busy=true;$('load').disabled=true;$('actions').hidden=true;$('progressBox').hidden=false;$('progress').max=entries.length;
 const b={format:'vozaky-golemio-backup-v1',recipe,entries:[]};let state='',started=Date.now();
 const update=()=>{let n=b.entries.length,sec=Math.floor((Date.now()-started)/1000);$('progress').value=n;$('status').textContent=n+' / '+entries.length+' · '+Math.round(n/entries.length*100)+' % · '+b.entries.filter(e=>!e.error).length+' úspěšně';$('detail').textContent=state+' · '+sec+' s · zbývá '+(n?'cca '+Math.ceil(sec/n*(entries.length-n))+' s':'odhaduji…')};
 const timer=setInterval(update,250);
 try{for(const e of entries){try{const response=await request(e,$('key').value.trim(),recipe.date,s=>{state=s;update()});const item={...e,distance_unit:e.distance_unit??recipe.distance_unit,response};try{normalize(item)}catch(err){item.error=err.message}b.entries.push(item)}catch(err){b.entries.push({...e,error:err.message})}update()}ready(b);show('')}finally{clearInterval(timer);busy=false;$('load').disabled=false}
};
$('backup').onclick=()=>download('golemio-'+backup.recipe.date+'.json',backup);
$('continue').onclick=()=>{if(project&&!confirm('Nahradit rozpracovaný vozák?'))return;project=buildProject(backup);openProject()};
$('file').onchange=async()=>{try{if(busy)throw Error('Počkej na načítání.');const data=JSON.parse(await $('file').files[0].text());if(data.format==='vozaky-golemio-backup-v1'){parseRecipe(data.recipe);if(!Array.isArray(data.entries))throw Error('Neplatná záloha.');ready(data)}else if(data.format==='vozaky-builder-v1'){if(!Array.isArray(data.trips)||!data.date)throw Error('Neplatný projekt.');if(project&&!confirm('Nahradit projekt?'))return;project=data;openProject()}else{$('recipe').value=JSON.stringify(data,null,2)}}catch(e){show(e.message)}finally{$('file').value=''}};
$('restore').onclick=()=>{try{if(project&&!confirm('Obnovit uloženou verzi?'))return;project=JSON.parse(localStorage.getItem(draft));openProject()}catch(e){show(e.message)}};
function el(tag,txt){const n=document.createElement(tag);if(txt!==undefined)n.textContent=txt;return n}
function button(txt,handler){const n=el('button',txt);n.onclick=handler;return n}
function field(value,onChange,placeholder='',type='text'){const n=el('input');n.type=type;n.value=value??'';n.placeholder=placeholder;n.onchange=()=>onChange(n.value);return n}
function select(options,value,change){const n=el('select');for(const [v,t] of options){const op=el('option',t);op.value=v;n.append(op)}n.value=value??'';n.onchange=()=>change(n.value);return n}
function control(label,node){const n=el('label',label);n.append(node);return n}
const expanded=new Set();
function openProject(){expanded.clear();$('editor').hidden=false;for(const k of ['date','label','order','depot','coverage'])$('p-'+k).value=project[k]??'';render();$('editor').scrollIntoView({behavior:'smooth'})}
for(const k of ['date','label','order','depot','coverage'])$('p-'+k).onchange=()=>{if(project){project[k]=$('p-'+k).value;refresh()}};
$('applyOrder').onclick=()=>{if(!project.order.trim()){show('Nejdřív zadej pořadí.');return}if(confirm('Použít toto pořadí u všech spojů?')){project.trips.forEach(t=>t.order=project.order);render()}};
$('sort').onclick=()=>{project.trips.sort((a,b)=>(minutes(a.stops[0]?.time)??Infinity)-(minutes(b.stops[0]?.time)??Infinity));render()};
function insert(pos,kind){
 const before=project.trips[pos-1],after=project.trips[pos],ref=before??after;
 const t={id:'manual-'+(globalThis.crypto?.randomUUID?.()??Date.now()+'-'+Math.random()),kind,line:ref?.line??'',order:ref?.order??project.order,continuation:null,stops:[emptyStop(before?.stops.at(-1)?.name??'',before?.stops.at(-1)?.time??null,0),emptyStop(after?.stops[0]?.name??'',after?.stops[0]?.time??null,null)]};
 if(kind==='pull_out')t.stops[0].name='Vozovna Kobylisy';if(kind==='pull_in')t.stops[1].name='Vozovna Kobylisy';
 project.trips.splice(pos,0,t);expanded.add(t.id);render();
}
function insertBar(pos){const row=el('div');row.className='actions insert';const opts=select(Object.entries(types),'transfer',()=>{});row.append(opts,button('+ Vložit úsek',()=>insert(pos,opts.value)));return row}
function render(){
 const list=$('trips');list.replaceChildren(insertBar(0));
 project.trips.forEach((t,index)=>{
  const d=el('details');d.open=expanded.has(t.id);d.ontoggle=()=>{if(d.open)expanded.add(t.id);else expanded.delete(t.id)};
  const summary=el('summary');const first=t.stops[0],last=t.stops.at(-1);summary.textContent=(index+1)+'. '+(t.line||'?')+'/'+(t.order||'?')+' · '+(first?.time??'–')+' '+(first?.name||'?')+' → '+(last?.name||'?')+' '+(last?.arrival??last?.time??'–')+' · '+types[t.kind];d.append(summary);
  const fields=el('div');fields.className='fields';fields.append(control('Linka',field(t.line,v=>{t.line=v;render()})),control('Pořadí',field(t.order,v=>{t.order=v;render()})),control('Typ',select(Object.entries(types),t.kind,v=>{t.kind=v;render()})),control('Návaznost',select([['','Automaticky'],['true','Spojit s předchozím'],['false','Samostatně']],t.continuation===null?'':String(t.continuation),v=>{t.continuation=v===''?null:v==='true';refresh()})));if(t.distance_unit)fields.append(el('small','Zdrojová jednotka: '+t.distance_unit+' (km v tabulce)'));d.append(fields);
  const actions=el('div');actions.className='actions';actions.append(button('↑',()=>{if(index){[project.trips[index-1],project.trips[index]]=[t,project.trips[index-1]];render()}}),button('↓',()=>{if(index<project.trips.length-1){[project.trips[index+1],project.trips[index]]=[t,project.trips[index+1]];render()}}),button('Odstranit spoj',()=>{if(confirm('Odstranit spoj?')){project.trips.splice(index,1);render()}}));d.append(actions);
  const scroll=el('div');scroll.className='scroll';const table=el('table'),header=el('tr');for(const s of ['Zastávka','Příj.','Odj.','km od předch.','Výkon','BP',''])header.append(el('th',s));table.append(header);
  t.stops.forEach((s,i)=>{
   const tr=el('tr'), cell=n=>{const td=el('td');td.append(n);tr.append(td)};
   const nm=field(s.name,v=>{s.name=v;refresh()},'Zastávka');nm.title=String(s.stop_id??'')+' '+(s.platform??'');cell(nm);
   for(const k of ['arrival','time'])cell(field(s[k],v=>{const c=clock(v);if(v&&!c){show('Čas musí být HH:MM, po půlnoci např. 24:10.');render();return}s[k]=c;refresh()},'HH:MM'));
   const km=field(i===0?0:s.km,v=>{s.km=number(v);refresh()},'?', 'number');km.step='0.001';km.min='0';km.disabled=i===0;cell(km);
   for(const k of ['duty','break'])cell(select([['','–'],['start','Od'],['end','Do']],s[k],v=>{s[k]=v||undefined;refresh()}));
   const b=el('div');b.className='actions';b.append(button('+',()=>{t.stops.splice(i+1,0,emptyStop());if(t.stops[i+2])t.stops[i+2].km=null;render()}),button('×',()=>{if(t.stops.length<=1)return;if(!confirm('Odstranit zastávku?'))return;t.stops.splice(i,1);if(t.stops[i])t.stops[i].km=i===0?0:null;render()}));cell(b);table.append(tr);
  });scroll.append(table);d.append(scroll,button('+ Zastávka na konec',()=>{t.stops.push(emptyStop());render()}));list.append(d,insertBar(index+1));
 });refresh();
}
function refresh(){const a=analyze(project);$('totals').textContent='Oběh '+a.total.toFixed(3)+' km'+(a.missing?' (neúplné)':'')+' · Osobní '+(a.duties.length?a.personal.toFixed(3)+' km'+(a.ownMissing?' (neúplné)':''):'nevyznačen')+' · '+project.trips.length+' spojů';
 const msgs=$('issues');msgs.replaceChildren();for(const [list,kind] of [[project.errors??[],'warn'],[a.errors,'error'],[a.warnings,'warn']])for(const x of list){const p=el('li',x);p.className=kind;msgs.append(p)}
 $('exportV').disabled=!!a.errors.length;$('exportT').disabled=!!a.errors.length||!a.duties.length;$('preview').disabled=!project.trips.length;persist();}
$('saveDraft').onclick=()=>download(basename()+'-projekt.json',project);
function incomplete(){return !project.errors?.length||confirm('Některé zadané spoje / značky nebyly načteny. Exportovat neúplný výsledek?')}
$('exportV').onclick=()=>{if(incomplete())download(basename()+'.json',vozaky(project))};
$('exportT').onclick=()=>{try{if(!incomplete())return;const a=analyze(project);if(a.ownMissing&&!confirm('Část osobních kilometrů není známá. Použít null pro dotčené části?'))return;download(project.date.slice(2).replaceAll('-','')+'-tramstats.json',tramstats(project,a))}catch(e){show(e.message)}};
function sheet(){const a=analyze(project),rows=[['Linka','Pořadí','Typ','Zastávka','Příjezd','Odjezd','km od předchozí','Výkon','BP']];
 for(const r of a.rows)rows.push([r.t.line,r.t.order,types[r.t.kind],r.s.name,r.s.arrival??'',r.s.time??'',r.i===0?'':number(r.s.km)??'',r.s.duty??'',r.s.break??'']);
 rows.push([],['Celkem km',a.total,a.missing?'NEÚPLNÉ':''],['Osobní km',a.duties.length?a.personal:'',a.ownMissing?'NEÚPLNÉ':'']);return rows}
$('csv').onclick=()=>{const safe=v=>{let s=String(v??'');if(/^[=+@\-]/.test(s))s="'"+s;return '"'+s.replaceAll('"','""')+'"'};download(basename()+'.csv','\uFEFF'+sheet().map(r=>r.map(safe).join(';')).join('\r\n'),'text/csv;charset=utf-8')};
$('preview').onclick=()=>{const tab=$('sheet');tab.replaceChildren();for(const [i,row] of sheet().entries()){const tr=el('tr');for(const v of row)tr.append(el(i?'td':'th',String(v)));tab.append(tr)}$('sheetBox').hidden=false;$('sheetTitle').textContent=project.date+' · '+project.label;$('sheetBox').scrollIntoView({behavior:'smooth'})};
$('print').onclick=()=>window.print();
