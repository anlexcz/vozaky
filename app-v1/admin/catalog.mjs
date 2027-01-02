export function filterEntries(entries, filters={}) {
  return entries.filter(e=>(!filters.date||e.date===filters.date)&&
    (!filters.line||e.lines.includes(Number(filters.line)))&&
    (!filters.order||e.order===Number(filters.order)))
    .sort((a,b)=>b.date.localeCompare(a.date)||a.line-b.line||a.order-b.order);
}
export function mountCatalog(root, request, openDetail) {
  const form=root.querySelector('#catalog-filters'), rows=root.querySelector('#catalog-rows'),
    status=root.querySelector('#catalog-status'), issues=root.querySelector('#catalog-issues');
  let entries=[], generation=0, loading=false, failed=false;
  function render(){
    const filters=Object.fromEntries(new FormData(form));
    const summary=root.querySelector('#catalog-filter-summary');
    const active=['date','line','order'].filter(key=>String(filters[key]??'').trim()!=='').length;
    if(summary)summary.textContent=active?'Filtry ('+active+' aktivní)':'Filtry';
    if(loading||failed)return;
    const visible=filterEntries(entries,filters);
    rows.replaceChildren();
    for(const e of visible){
      const tr=document.createElement('tr');
      for(const [index,value] of [e.date,e.lines.join(' + '),e.order,e.public?'Veřejný':'Neveřejný',e.status==='warning'?'Upozornění':'Validní'].entries()){
        const td=document.createElement('td');td.textContent=String(value);td.setAttribute('data-label',['Datum','Linky','Pořadí','Viditelnost','Stav'][index]);tr.append(td);
      }
      const td=document.createElement('td'), button=document.createElement('button');
      button.type='button';button.textContent='Otevřít';button.setAttribute('aria-label','Otevřít vozák '+e.date+' '+e.lines.join(' + ')+' / '+e.order);
      button.addEventListener('click',()=>openDetail({date:e.date,line:e.line,order:e.order}));
      td.setAttribute('data-label','Detail');td.append(button);tr.append(td);rows.append(tr);
    }
    status.textContent=visible.length?('Vozáky: '+visible.length+' / '+entries.length):(entries.length?'Žádné odpovídající vozáky.':'Žádné uložené vozáky.');
  }
  async function refresh(){
    const g=++generation;loading=true;failed=false;entries=[];rows.replaceChildren();issues.replaceChildren();status.textContent='Načítám…';
    const timer=setTimeout(()=>{if(g!==generation||!loading)return;for(let n=0;n<3;n++){const tr=document.createElement('tr');tr.className='admin-skeleton-row';tr.setAttribute('aria-hidden','true');for(let j=0;j<6;j++){const td=document.createElement('td');const bar=document.createElement('span');bar.className='admin-skeleton';td.append(bar);tr.append(td);}rows.append(tr);}},250);
    try{
      const r=await request('catalog',{});if(g!==generation)return;
      if(r.status!==200||!Array.isArray(r.body.entries))throw new Error('catalog');
      entries=r.body.entries;
      for(const issue of r.body.issues??[]){const li=document.createElement('li');li.textContent=issue.file+': '+issue.message;const m=issue.file.match(/^\d{4}\/\d{2}\/(\d{4}-\d{2}-\d{2})\/(\d+)-(\d+)\.json$/);if(m){const b=document.createElement('button');b.type='button';b.textContent='Spravovat nevalidní vozák';b.onclick=()=>openDetail({date:m[1],line:Number(m[2]),order:Number(m[3])});li.append(' ',b);}issues.append(li);}
      loading=false;render();
    }catch{if(g===generation){loading=false;failed=true;rows.replaceChildren();issues.replaceChildren();status.textContent='Katalog nelze načíst.';}}finally{clearTimeout(timer);}
  }
  form.addEventListener('submit',e=>{e.preventDefault();render();});
  form.addEventListener('reset',e=>{
    e.preventDefault();
    for(const key of ['date','line','order'])form.elements.namedItem(key).value='';
    render();
  });
  root.querySelector('#catalog-refresh').addEventListener('click',refresh);
  refresh();
  return {refresh};
}
