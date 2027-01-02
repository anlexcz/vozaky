// Mount only in an authorized admin page. request(action, body) returns API response.
export function mountImport(root, request, onSaved=()=>{}) {
  const file=root.querySelector('#import-file'), status=root.querySelector('#import-status'),
    preview=root.querySelector('#import-preview'), diagnostics=root.querySelector('#import-diagnostics'),
    confirm=root.querySelector('#import-confirm');
  let generation=0, pending=null, busy=false;
  const editor=root.querySelector('#import-editor');
  const check=root.querySelector('#import-check');
  const fresh=root.querySelector('#import-new');
  const reset=()=>{pending=null;confirm.textContent='Importovat neveřejně';confirm.disabled=true;preview.replaceChildren();diagnostics.replaceChildren();};
  const item=(label,value)=>{const dt=document.createElement('dt'),dd=document.createElement('dd');dt.textContent=label;dd.textContent=String(value);preview.append(dt,dd);};
  function existingLink(parent,identity){
    if(!identity)return;
    const link=document.createElement('a');
    link.href='/admin?'+new URLSearchParams({view:'detail',date:identity.date,line:String(identity.line),order:String(identity.order)});
    link.textContent='Otevřít správu vozáku';
    const wrapper=document.createElement('span');wrapper.append(document.createTextNode(' '),link);parent.append(wrapper);
  }
  async function validateText(json){
    const g=++generation;reset();status.textContent='Kontroluji JSON…';
    try{const r=await request('validate',{json});if(g!==generation)return;const v=r.body;renderDiagnostics(diagnostics,v);if(!v.valid||!v.preview){status.textContent='JSON není validní.';return;}const p=v.preview;for(const [k,val] of [['Datum',p.date],['Linky',p.lines.join(', ')],['Pořadí',p.order],['Jízdy',p.trips],['Zastávkové události',p.stops]])item(k,val);if(p.exists){status.textContent='Vozák již existuje. Použijte aktualizaci ve správě.';existingLink(status,v.identity);return;}pending=json;confirm.disabled=busy;status.textContent=v.warning_count?'Validní s upozorněními.':'Validní JSON.';}catch{if(g===generation)status.textContent='Kontrola selhala.';}
  }
  editor?.addEventListener('input',()=>{generation++;reset();status.textContent='Změny nejsou ověřeny.';});
  check?.addEventListener('click',()=>validateText(editor.value));
  fresh?.addEventListener('click',()=>{generation++;reset();file.value='';editor.value=JSON.stringify({version:'1.0',date:'',lines:[],order:1,public:false,trips:[]},null,2);editor.dispatchEvent(new Event('json-editor-refresh'));status.textContent='Vyplňte údaje a ověřte JSON.';});
  const source=file.closest('.import-file-source');
  if(source){
    source.addEventListener('dragover',event=>{
      if(!Array.from(event.dataTransfer?.types??[]).includes('Files'))return;
      event.preventDefault();
      event.dataTransfer.dropEffect=busy?'none':'copy';
      if(!busy)source.classList.add('import-drag-active');
    });
    source.addEventListener('dragleave',event=>{
      if(!source.contains(event.relatedTarget))source.classList.remove('import-drag-active');
    });
    source.addEventListener('drop',event=>{
      event.preventDefault();
      source.classList.remove('import-drag-active');
      if(busy||file.disabled||!event.dataTransfer?.files.length)return;
      file.files=event.dataTransfer.files;
      file.dispatchEvent(new Event('change',{bubbles:true}));
    });
  }
  file.addEventListener('change',async()=>{
    const g=++generation;reset();status.textContent='';
    const f=file.files[0];if(editor){editor.value='';editor.dispatchEvent(new Event('json-editor-refresh'));}if(!f)return;
    if(file.files.length>1){
      const files=[...file.files],ready=[],seen=new Set();
      for(const [index,f] of files.entries()){
        if(g!==generation)return;
        status.textContent='Kontroluji '+(index+1)+' z '+files.length+' souborů…';
        const li=document.createElement('li');li.className='batch-result';
        let message,kind;
        try{
          if(f.size>8*1024*1024){kind='invalid';message='Soubor je příliš velký.';}
          else{
            const json=await f.text();if(g!==generation)return;
            const r=await request('validate',{json},{silent:true});if(g!==generation)return;
            const v=r.body,p=v.preview;
            if(!v.valid||!p){kind='invalid';message='Nevalidní JSON';}
            else if(p.exists){kind='conflict';message='Již existuje – nepřepíše se';existingLink(li,v.identity);}
            else{
              if(!v.identity)throw Error('Missing validated identity');
              const identity=JSON.stringify([v.identity.date,v.identity.line,v.identity.order]);
              if(seen.has(identity)){kind='conflict';message='Opakovaná identita v dávce';}
              else{seen.add(identity);ready.push(f);kind='ready';message='Připraveno: '+p.date+' | '+p.lines.join('+')+'/'+p.order;}
            }
            const nested=document.createElement('ul');renderDiagnostics(nested,v);if(nested.childNodes.length)li.append(nested);
          }
        }catch{kind='failed';message='Kontrolu nelze dokončit.';}
        if(g!==generation)return;
        li.classList.add('batch-'+kind);if(kind==='ready')li.style.borderLeftColor='var(--success)';li.prepend(document.createTextNode(f.name+': '+message));diagnostics.append(li);
      }
      pending=ready.length?ready:null;confirm.disabled=busy||!pending;confirm.textContent='Importovat neveřejně ('+ready.length+')';
      status.textContent='Připraveno '+ready.length+' z '+files.length+' souborů. Uloží se pouze připravené vozáky, neveřejně.';
      return;
    }
    if(f.size>8*1024*1024){status.textContent='Soubor je příliš velký.';return;}
    status.textContent='Kontroluji JSON…';
    try{
      const json=await f.text();if(g!==generation)return;if(editor){editor.value=json;editor.dispatchEvent(new Event('json-editor-refresh'));}
      const r=await request('validate',{json});if(g!==generation)return;
      const v=r.body;
      renderDiagnostics(diagnostics,v);
      if(!v.valid||!v.preview){status.textContent='Import nelze provést.';return;}
      const p=v.preview;
      for(const [k,val] of [['Datum',p.date],['Linky',p.lines.join(', ')],['Pořadí',p.order],['Jízdy',p.trips],['Zastávkové události',p.stops]])item(k,val);
      if(p.exists){status.textContent='Vozák již existuje. Použijte aktualizaci ve správě.';existingLink(status,v.identity);return;}
      pending=json;confirm.disabled=busy;
      status.textContent=v.warning_count?'Validní s upozorněními.':'Validní JSON.';
    }catch{if(g===generation)status.textContent='Kontrola selhala.';}
  });
  confirm.addEventListener('click',async()=>{
    if(busy||pending===null)return;
    const g=generation,json=pending;busy=true;confirm.disabled=true;file.disabled=true;if(editor)editor.disabled=true;if(check)check.disabled=true;if(fresh)fresh.disabled=true;
    try{
      if(Array.isArray(json)){const files=json;pending=null;confirm.textContent='Importovat neveřejně';for(const row of diagnostics.querySelectorAll('.batch-ready'))row.remove();let saved=0;const counts={created:0,duplicate:0,conflict:0,invalid:0,failed:0};for(const [index,f] of files.entries()){status.textContent='Importuji '+(index+1)+' z '+files.length+' souborů: '+f.name;const li=document.createElement('li');try{if(f.size>8*1024*1024)throw Error('Soubor je příliš velký.');const r=await request('import',{json:await f.text()},{silent:true});const state=r.body.status; if(state==='created')saved++;const kind=Object.hasOwn(counts,state)?state:'failed';counts[kind]++;li.className='batch-result batch-'+kind;li.textContent=f.name+': '+({created:'Uloženo',duplicate:'Identický vozák',conflict:'Existuje – nepřepsáno',invalid:'Nevalidní JSON'}[state]??'Import selhal');const nested=document.createElement('ul');renderDiagnostics(nested,r.body.validation??{});if(nested.childNodes.length)li.append(nested);}catch(e){counts.failed++;li.className='batch-result batch-failed';li.textContent=f.name+': '+(f.size>8*1024*1024?'Soubor je příliš velký.':'Výsledek importu nelze potvrdit. Před opakováním zkontroluj katalog.');}diagnostics.append(li);}if(saved)onSaved();status.textContent='Uloženo '+saved+' z '+files.length+' připravených souborů. Identické: '+counts.duplicate+'; konflikty: '+counts.conflict+'; nevalidní: '+counts.invalid+'; selhání: '+counts.failed+'.';return;}
      status.textContent='Importuji vozák…';
      const r=await request('import',{json});
      if(r.status===201)onSaved();
      if(g!==generation)return;
      if(r.body.status==='created'||r.body.status==='duplicate'){reset();status.textContent=r.body.status==='created'?'Vozák uložen.':'Vozák již existuje.';}
      else if(r.status===409){reset();status.textContent='Vozák mezitím vznikl. Použijte správu.';}
      else status.textContent='Import selhal.';
    }catch{status.textContent='Výsledek importu nelze potvrdit. Před opakováním zkontroluj katalog.';}
    finally{busy=false;file.disabled=false;if(editor)editor.disabled=false;if(check)check.disabled=false;if(fresh)fresh.disabled=false;confirm.disabled=pending===null;}
  });
}

function renderDiagnostics(list,validation){
  const groups=[['error','Chyby',validation.errors??[]],['warning','Upozornění',validation.warnings??[]]];
  list.replaceChildren();
  if(!groups.some(g=>g[2].length))return;
  for(const [kind,label,items] of groups){
    if(!items.length)continue;
    const li=document.createElement('li'),heading=document.createElement('strong'),nested=document.createElement('ul');
    li.className='diagnostic-group diagnostic-'+kind;heading.textContent=label+' ('+items.length+')';
    for(const d of items){const row=document.createElement('li');row.textContent=(d.path??'')+' '+d.message;nested.append(row);}
    li.append(heading,nested);list.append(li);
  }
}
