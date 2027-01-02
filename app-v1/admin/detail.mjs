export function sameIdentity(a,b){
  return a.date===b.date&&a.line===b.line&&a.order===b.order;
}
export function mountDetail(root,request,onChange,ask=message=>window.confirm(message),showGraphics=()=>{}){
  const get=id=>root.querySelector('#detail-'+id);
  const status=get('status'),summary=get('summary'),file=get('file'),diagnostics=get('diagnostics'),
    update=get('update'),publish=get('publish'),remove=get('delete');
  const graphics=get('graphics'),panel=root.querySelector('#graphics-panel'),graphicsStatus=root.querySelector('#graphics-status');
  const edit=get('edit'),download=get('export'),editor=get('editor'),editorPanel=get('editor-panel'),check=get('check');
  let graphicsGeneration=0,releasePhoto=()=>{};
  function resetGraphics(){graphicsGeneration++;releasePhoto();releasePhoto=()=>{};if(panel)panel.hidden=true;const loading=root.querySelector('#graphics-loading'),retry=root.querySelector('#graphics-retry');if(loading)loading.hidden=true;if(retry){retry.hidden=true;retry.onclick=null;}const all=root.querySelector('#graphics-download-all');if(all){all.hidden=true;all.disabled=true;all.onclick=null;}const pagination=root.querySelector('#graphics-pagination');if(pagination)pagination.hidden=true;for(const id of ['graphics-prev','graphics-next']){const button=root.querySelector('#'+id);if(button)button.onclick=null;}if(graphicsStatus)graphicsStatus.textContent='';root.querySelector('#graphics-preview')?.replaceChildren();root.querySelector('#graphics-stop-list')?.replaceChildren();for(const key of ['scope','format','mode','photo']){const el=root.querySelector('#graphics-'+key);if(el)el.onchange=null;}const clear=root.querySelector('#graphics-photo-clear');if(clear)clear.onclick=null;}
  let id=null,current=null,pending=null,generation=0,selection=0,busy=false;
  function controls(){
    if(graphics)graphics.disabled=busy||!current||current.invalid;
    if(edit)edit.disabled=busy||!current;if(download)download.disabled=busy||!current;if(check)check.disabled=busy||!current;
    if(editor)editor.disabled=busy||!current;
    file.disabled=busy||!current;remove.disabled=busy||!current;publish.disabled=busy||!current||current.invalid;
    update.disabled=busy||!current||pending===null;
  }
  function clear(){if(editorPanel)editorPanel.hidden=true;if(editor){editor.value='';editor.dispatchEvent(new Event('json-editor-refresh'));}resetGraphics();current=null;pending=null;selection++;file.value='';summary.replaceChildren();diagnostics.replaceChildren();controls();}
  async function open(identity){
    const g=++generation;id={...identity};clear();status.textContent='Načítám…';
    const timer=setTimeout(()=>{if(g!==generation||current)return;for(let n=0;n<5;n++){for(const tag of ['dt','dd']){const el=document.createElement(tag);el.className='admin-skeleton';el.setAttribute('aria-hidden','true');summary.append(el);}}},250);
    try{
      const r=await request('detail',id);
      if(g!==generation)return;
      if(r.status!==200)throw Error('detail');
      summary.replaceChildren();current=r.body;
      for(const [k,v] of [['Datum',current.data.date],['Linky',current.data.lines.join(' + ')],['Pořadí',current.data.order],['Viditelnost',current.data.public?'Veřejný':'Neveřejný'],['Jízdy',current.data.trips.length]]){
        const dt=document.createElement('dt'),dd=document.createElement('dd');dt.textContent=k;dd.textContent=String(v);summary.append(dt,dd);
      }
      publish.textContent=current.data.public?'Skrýt vozák':'Zveřejnit vozák';status.textContent=current.invalid?'Nevalidní uložený vozák. Nahrajte opravený JSON nebo jej smažte. Náhrada bude neveřejná.':'';
    }catch{if(g===generation){current=null;summary.replaceChildren();status.textContent='Detail nelze načíst.';}}
    finally{clearTimeout(timer);if(g===generation)controls();}
  }
  edit?.addEventListener('click',()=>{if(!editorPanel.hidden)return;selection++;pending=null;diagnostics.replaceChildren();file.value='';controls();editorPanel.hidden=false;editor.value=current.raw??JSON.stringify(current.data,null,2);editor.dispatchEvent(new Event('json-editor-refresh'));});
  download?.addEventListener('click',()=>{const blob=new Blob([current.raw??JSON.stringify(current.data,null,2)+'\n'],{type:'application/json'});const url=URL.createObjectURL(blob),a=document.createElement('a');a.href=url;a.download=id.date.replaceAll('-','').slice(2)+'-'+id.line+'-'+id.order+'.json';a.click();setTimeout(()=>URL.revokeObjectURL(url),30000);});
  editor?.addEventListener('input',()=>{selection++;pending=null;diagnostics.replaceChildren();controls();status.textContent='Změny nejsou ověřeny.';});
  check?.addEventListener('click',async()=>{const g=generation,s=++selection;pending=null;controls();diagnostics.replaceChildren();status.textContent='Kontroluji změny…';try{const json=editor.value,r=await request('validate',{json});if(g!==generation||s!==selection)return;renderDiagnostics(diagnostics,r.body);if(!r.body.valid||!sameIdentity(id,r.body.identity)){status.textContent='Neplatný JSON nebo změněná identita.';return;}pending=json;status.textContent='Změny ověřeny. Pro uložení zvolte Aktualizovat.';}catch{if(g===generation&&s===selection)status.textContent='Kontrola selhala.';}finally{controls();}});
  const source=file.closest('.import-file-source');
  if(source){
    source.addEventListener('dragover',event=>{
      if(!Array.from(event.dataTransfer?.types??[]).includes('Files'))return;
      event.preventDefault();
      event.dataTransfer.dropEffect=busy||file.disabled?'none':'copy';
      if(!busy&&!file.disabled)source.classList.add('import-drag-active');
    });
    source.addEventListener('dragleave',event=>{
      if(!source.contains(event.relatedTarget))source.classList.remove('import-drag-active');
    });
    source.addEventListener('drop',event=>{
      event.preventDefault();
      source.classList.remove('import-drag-active');
      if(busy||file.disabled||!current||!event.dataTransfer?.files.length)return;
      if(event.dataTransfer.files.length!==1){status.textContent='Pro aktualizaci vyber právě jeden JSON soubor.';return;}
      file.files=event.dataTransfer.files;
      file.dispatchEvent(new Event('change',{bubbles:true}));
    });
  }
  file.addEventListener('change',async()=>{
    const g=generation,s=++selection;pending=null;diagnostics.replaceChildren();controls();
    const f=file.files[0];if(!f||!current)return;
    if(editorPanel)editorPanel.hidden=true;
    if(f.size>8*1024*1024){status.textContent='Soubor je příliš velký.';return;}
    status.textContent='Kontroluji náhradu…';
    try{
      const json=await f.text();if(g!==generation||s!==selection)return;
      const r=await request('validate',{json});if(g!==generation||s!==selection)return;
      renderDiagnostics(diagnostics,r.body);
      if(!r.body.valid||!sameIdentity(id,r.body.identity)){status.textContent='Neplatný JSON nebo jiná identita oběhu.';return;}
      pending=json;status.textContent=current.invalid?'Náhrada připravena. Vozák bude neveřejný.':'Náhrada připravena. Viditelnost zůstane zachována.';
    }catch{if(g===generation&&s===selection)status.textContent='Kontrola selhala.';}
    finally{if(g===generation&&s===selection)controls();}
  });
  async function mutate(action,extra,message){
    if(busy||!current)return;
    const g=generation,target={...id},original=current,selected=selection;
    busy=true;controls();
    let accepted=false;
    try{const answer=ask(message,action);accepted=typeof answer==='boolean'?answer:await answer;}catch{}
    if(!accepted||g!==generation||current!==original||selection!==selected){busy=false;controls();return;}
    resetGraphics();
    try{
      const r=await request(action,{...target,...extra,hash:current.hash});
      if(g!==generation){if(r.status===200||r.status===409)onChange();return;}
      if(r.status===409){clear();status.textContent='Soubor se změnil. Otevřete detail znovu.';onChange();return;}
      if(r.status!==200)throw Error('mutation');
      if(action==='delete'){clear();status.textContent='Vozák odstraněn.';}
      else {await open(target);if(generation===g+1&&current&&!current.invalid)status.textContent='Změna uložena.';}
      onChange();
    }catch{if(g===generation)status.textContent='Výsledek operace nelze potvrdit. Před opakováním zkontroluj aktuální stav vozáku v katalogu.';}
    finally{busy=false;controls();}
  }
  update.addEventListener('click',()=>{if(pending!==null)mutate('update',{json:pending},'Nahradit uložený vozák?');});
  publish.addEventListener('click',()=>{if(current)mutate('publish',{public:!current.data.public},current.data.public?'Skrýt vozák?':'Zveřejnit jízdní řád?');});
  remove.addEventListener('click',()=>mutate('delete',{},'Trvale odstranit vozák? Tuto akci nelze vrátit.'));
  graphics?.addEventListener('click',async()=>{
    if(!current||busy||current.invalid)return;
    resetGraphics();showGraphics();const g=graphicsGeneration;panel.hidden=false;graphicsStatus.textContent='Načítám podklady…';
    const settings=panel.querySelector('.graphics-settings'),loading=root.querySelector('#graphics-loading'),retry=root.querySelector('#graphics-retry');settings.inert=true;loading.hidden=false;retry.hidden=true;retry.onclick=()=>{if(g===graphicsGeneration)graphics.click();};
    try{const r=await request('graphics',{...id});if(g!==graphicsGeneration)return;
      if(r.status!==200)throw Error('graphics');
      const [{buildCirculationModel},{renderPages,prepareGraphicsFonts},{decodePreferences,encodePreferences,choose,stopCatalog,PREFS_KEY}]=await Promise.all([import('/adapter.mjs'),import('/renderer.js'),import('/preferences.js')]);
      let prefs=new Map();try{prefs=decodePreferences(JSON.parse(localStorage.getItem(PREFS_KEY)));}catch{}
      const stopList=root.querySelector('#graphics-stop-list');
      await prepareGraphicsFonts();if(g!==graphicsGeneration)return;
      const preview=root.querySelector('#graphics-preview');
      const pagination=root.querySelector('#graphics-pagination'),prev=root.querySelector('#graphics-prev'),next=root.querySelector('#graphics-next'),pageNumber=root.querySelector('#graphics-page-number');
      const downloadAll=root.querySelector('#graphics-download-all');
      settings.inert=false;loading.hidden=true;
      let pageIndex=0;
      const showPage=()=>{if(g!==graphicsGeneration)return;const sections=[...preview.children];pageIndex=Math.max(0,Math.min(pageIndex,sections.length-1));sections.forEach((section,i)=>section.hidden=i!==pageIndex);pagination.hidden=sections.length<2;pageNumber.textContent=sections.length?`${pageIndex+1} / ${sections.length}`:'';prev.disabled=pageIndex===0;next.disabled=pageIndex>=sections.length-1;};
      prev.onclick=()=>{pageIndex--;showPage();};next.onclick=()=>{pageIndex++;showPage();};
      const photoInput=root.querySelector('#graphics-photo'),photoPanel=root.querySelector('#graphics-photo-panel'),photoStatus=root.querySelector('#graphics-photo-status');
      let photo=null,photoVersion=0;
      const photoClear=root.querySelector('#graphics-photo-clear');photoClear.disabled=true;
      photoInput.value='';photoStatus.textContent='';
      releasePhoto=()=>{photoVersion++;photo?.close();photo=null;photoInput.value='';photoStatus.textContent='';photoClear.disabled=true;};
      const refresh=()=>{
        if(g!==graphicsGeneration)return;
        preview.replaceChildren();pagination.hidden=true;downloadAll.hidden=true;downloadAll.disabled=true;downloadAll.onclick=null;
        photoPanel.hidden=root.querySelector('#graphics-format').value!=='story';
        try{
          const model=buildCirculationModel(r.body.data,{own:root.querySelector('#graphics-scope').value==='own',stopPreferences:prefs});
          stopList.replaceChildren();
          for(const group of stopCatalog(model)){
            const heading=document.createElement('h3');heading.textContent='Linka '+group.line;stopList.append(heading);
            for(const stop of group.stops){
              const label=document.createElement('label'),select=document.createElement('select');
              label.textContent=stop.name+' ';
              for(const [value,name] of [['auto','Automaticky'],['show','Zobrazit'],['hide','Skrýt']]){
                const option=document.createElement('option');option.value=value;option.textContent=name;select.append(option);
              }
              select.value=prefs.get(group.line)?.get(stop.key)??'auto';
              select.disabled=stop.optional===0;
              if(select.disabled)label.append(' (povinná) ');
              select.dataset.line=group.line;select.dataset.stopKey=stop.key;
              select.addEventListener('change',()=>{if(g!==graphicsGeneration)return;const focused=document.activeElement===select;choose(prefs,group.line,stop.name,select.value);try{localStorage.setItem(PREFS_KEY,JSON.stringify(encodePreferences(prefs)));}catch{}refresh();if(focused){const replacement=[...stopList.querySelectorAll('select')].find(item=>item.dataset.line===String(group.line)&&item.dataset.stopKey===String(stop.key));if(replacement&&!replacement.disabled)replacement.focus({preventScroll:true});else root.querySelector('#graphics-stops summary')?.focus();}});
              label.append(select);stopList.append(label);
            }
          }
          const pages=renderPages(()=>document.createElement('canvas'),model,{format:root.querySelector('#graphics-format').value,mode:root.querySelector('#graphics-mode').value,photo:photoPanel.hidden?null:photo});
          const format=root.querySelector('#graphics-format').value;
          const base=r.body.data.date+'-'+r.body.data.lines.join('+')+'-'+r.body.data.order+'-'+format;
          if(!pages.length)throw Error('Pro zvolený rozsah nejsou dostupné žádné stránky.');
          const files=new Array(pages.length).fill(null);let finished=0,failed=0;
          graphicsStatus.textContent=`Připravuji PNG (0 / ${pages.length})…`;
          downloadAll.hidden=pages.length<2;
          downloadAll.onclick=()=>{if(g!==graphicsGeneration||files.some(file=>!file))return;for(const file of files){const url=URL.createObjectURL(file),a=document.createElement('a');a.href=url;a.download=file.name;a.click();setTimeout(()=>URL.revokeObjectURL(url),30000);}};
          pages.forEach((canvas,i)=>{
            const section=document.createElement('section'),download=document.createElement('button'),share=document.createElement('button');
            const filename=base+(pages.length>1?'-'+(i+1):'')+'.png';
            download.type=share.type='button';download.textContent='Stáhnout PNG'+(pages.length>1?' '+(i+1)+' / '+pages.length:'');share.textContent='Sdílet';download.disabled=true;share.hidden=true;
            section.append(canvas,download,share);preview.append(section);
            canvas.toBlob(blob=>{
              if(g!==graphicsGeneration||!preview.contains(section))return;
              finished++;if(!blob)failed++;
              graphicsStatus.textContent=finished===pages.length?(failed?`PNG připraveny: ${finished-failed} / ${pages.length}. Některé obrázky nelze vytvořit.`:`${pages.length} obrázků připraveno.`):`Připravuji PNG (${finished} / ${pages.length})…`;
              if(!blob)return;
              const file=new File([blob],filename,{type:'image/png'});
              files[i]=file;downloadAll.disabled=files.some(item=>!item);
              download.disabled=false;
              download.onclick=()=>{
                if(g!==graphicsGeneration||!preview.contains(section))return;
                const url=URL.createObjectURL(blob),a=document.createElement('a');a.href=url;a.download=filename;a.click();setTimeout(()=>URL.revokeObjectURL(url),30000);
              };
              let canShare=false;
              try{canShare=typeof navigator.share==='function'&&navigator.canShare?.({files:[file]})===true;}catch{}
              if(canShare){
                share.hidden=false;share.onclick=async()=>{if(g!==graphicsGeneration||!preview.contains(section))return;try{await navigator.share({files:[file]});}catch(e){if(g===graphicsGeneration&&preview.contains(section)&&e.name!=='AbortError')graphicsStatus.textContent='Sdílení se nezdařilo.';}};
              }
            },'image/png');
          });
          showPage();
        }catch(e){preview.replaceChildren();pagination.hidden=true;downloadAll.hidden=true;downloadAll.disabled=true;downloadAll.onclick=null;graphicsStatus.textContent=e.message||'Náhled nelze vytvořit.';}
      };
      photoInput.onchange=async()=>{
        const v=++photoVersion;const file=photoInput.files[0];photo?.close();photo=null;photoClear.disabled=!file;photoStatus.textContent='';refresh();
        if(!file)return;
        if(!['image/jpeg','image/png','image/webp'].includes(file.type)||file.size>20*1024*1024){photoStatus.textContent='Použij JPEG, PNG nebo WebP do 20 MB.';return;}
        photoStatus.textContent='Načítám fotografii…';
        try{
          const bitmap=await createImageBitmap(file,{imageOrientation:'from-image'});
          if(g!==graphicsGeneration||v!==photoVersion){bitmap.close();return;}
          if(bitmap.width*bitmap.height>40000000){bitmap.close();throw Error('size');}
          photo=bitmap;photoStatus.textContent='Fotografie načtena.';refresh();
        }catch{if(g===graphicsGeneration&&v===photoVersion)photoStatus.textContent='Fotografii nelze načíst nebo je příliš velká.';}
      };
      root.querySelector('#graphics-photo-clear').onclick=()=>{releasePhoto();refresh();};
      for(const key of ['scope','format','mode'])root.querySelector('#graphics-'+key).onchange=()=>{pageIndex=0;refresh();};
      refresh();
    }catch{if(g===graphicsGeneration){loading.hidden=true;settings.inert=true;retry.hidden=false;graphicsStatus.textContent='Podklady nelze načíst. Zkus načtení zopakovat.';}}
  });
  controls();return {open,closeGraphics:resetGraphics};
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
