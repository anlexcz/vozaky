// Mount only in an authorized admin page. request(action, body) returns API response.
export function mountImport(root, request) {
  const file=root.querySelector('#import-file'), status=root.querySelector('#import-status'),
    preview=root.querySelector('#import-preview'), diagnostics=root.querySelector('#import-diagnostics'),
    confirm=root.querySelector('#import-confirm');
  let generation=0, pending=null, busy=false;
  const reset=()=>{pending=null;confirm.disabled=true;preview.replaceChildren();diagnostics.replaceChildren();};
  const item=(label,value)=>{const dt=document.createElement('dt'),dd=document.createElement('dd');dt.textContent=label;dd.textContent=String(value);preview.append(dt,dd);};
  file.addEventListener('change',async()=>{
    const g=++generation;reset();status.textContent='';
    const f=file.files[0];if(!f)return;
    if(f.size>8*1024*1024){status.textContent='Soubor je příliš velký.';return;}
    status.textContent='Kontroluji JSON…';
    try{
      const json=await f.text();if(g!==generation)return;
      const r=await request('validate',{json});if(g!==generation)return;
      const v=r.body;
      for(const d of [...(v.errors??[]),...(v.warnings??[])]){const li=document.createElement('li');li.textContent=(d.path??'')+' '+d.message;diagnostics.append(li);}
      if(!v.valid||!v.preview){status.textContent='Import nelze provést.';return;}
      const p=v.preview;
      for(const [k,val] of [['Datum',p.date],['Linky',p.lines.join(', ')],['Pořadí',p.order],['Jízdy',p.trips],['Zastávkové události',p.stops]])item(k,val);
      if(p.exists){status.textContent='Vozák již existuje. Použijte aktualizaci ve správě.';return;}
      pending=json;confirm.disabled=busy;
      status.textContent=v.warning_count?'Validní s upozorněními.':'Validní JSON.';
    }catch{if(g===generation)status.textContent='Kontrola selhala.';}
  });
  confirm.addEventListener('click',async()=>{
    if(busy||pending===null)return;
    const g=generation,json=pending;busy=true;confirm.disabled=true;file.disabled=true;
    try{
      const r=await request('import',{json});
      if(g!==generation)return;
      if(r.body.status==='created'||r.body.status==='duplicate'){reset();status.textContent=r.body.status==='created'?'Vozák uložen.':'Vozák již existuje.';}
      else if(r.status===409){reset();status.textContent='Vozák mezitím vznikl. Použijte správu.';}
      else status.textContent='Import selhal.';
    }catch{status.textContent='Import selhal.';}
    finally{busy=false;file.disabled=false;confirm.disabled=pending===null;}
  });
}
