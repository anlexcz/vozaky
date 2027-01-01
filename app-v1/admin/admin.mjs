import {mountImport} from './import.mjs';
import {mountCatalog} from './catalog.mjs';
import {mountDetail} from './detail.mjs';
// The future authenticated HTTP adapter supplies request. No mock login or production endpoint.
export function mountAdmin(root,request){
  if(typeof request!=='function')throw new TypeError('Authenticated request adapter required');
  for(const editor of root.querySelectorAll('#import-editor,#detail-editor')) enhanceJsonEditor(editor);
  request=withOperationFeedback(root,request);
  const views=[...root.querySelectorAll('[data-view]')];
  function show(name,moveFocus=true){
    for(const view of views)view.hidden=view.dataset.view!==name;
    for(const button of root.querySelectorAll('nav [data-panel]')){
      if(button.dataset.panel===name||(['detail','graphics'].includes(name)&&button.dataset.panel==='catalog'))button.setAttribute('aria-current','page');
      else button.removeAttribute('aria-current');
    }
    if(moveFocus){
      const heading=views.find(view=>view.dataset.view===name)?.querySelector('h1');
      if(heading){heading.tabIndex=-1;heading.focus();}
    }
  }
  let catalog;
  const detail=mountDetail(root,request,()=>catalog.refresh(),(message,action)=>confirmOperation(root,message,action),()=>show('graphics'));
  catalog=mountCatalog(root,request,id=>{show('detail');detail.open(id);});
  mountImport(root,request,()=>catalog.refresh());
  for(const button of root.querySelectorAll('[data-panel]'))button.addEventListener('click',()=>{detail.closeGraphics();show(button.dataset.panel);if(button.dataset.panel==='catalog')catalog.refresh();});
  root.querySelector('#graphics-back').addEventListener('click',()=>{detail.closeGraphics();show('detail');});
  show('catalog',false);
  const params=new URLSearchParams(window.location.search);
  const date=params.get('date'),line=params.get('line'),order=params.get('order'),view=params.get('view');
  if(['detail','graphics'].includes(view)&&/^\d{4}-\d{2}-\d{2}$/.test(date??'')&&/^[1-9]\d{0,9}$/.test(line??'')&&/^[1-9]\d{0,9}$/.test(order??'')&&Number(line)<=2147483647&&Number(order)<=2147483647){
    show('detail',false);
    detail.open({date,line:Number(line),order:Number(order)}).then(()=>{
      const button=root.querySelector('#detail-graphics');
      if(view==='graphics'&&!root.querySelector('[data-view=detail]').hidden&&button&&!button.disabled)button.click();
    });
  }
}

function enhanceJsonEditor(editor){
  const wrap=document.createElement('div'), gutter=document.createElement('pre'), paint=document.createElement('pre');
  wrap.className='json-editor-wrap';gutter.className='json-editor-gutter';paint.className='json-editor-paint';
  gutter.setAttribute('aria-hidden','true');paint.setAttribute('aria-hidden','true');
  editor.before(wrap);wrap.append(gutter,paint,editor);editor.wrap='off';
  function scroll(){paint.scrollTop=editor.scrollTop;paint.scrollLeft=editor.scrollLeft;gutter.scrollTop=editor.scrollTop;}
  function render(){
    const value=editor.value;
    const large=value.length>200000;
    wrap.classList.toggle('json-editor-plain',large);
    gutter.textContent=large?'':Array.from({length:value.split('\n').length},(_,i)=>i+1).join('\n')+'\n';
    paint.replaceChildren();
    if(!large){
      const pattern=/"(?:\\.|[^"\\])*"(?:\s*(?=:))?|-?\b\d+(?:\.\d+)?(?:[eE][+-]?\d+)?\b|\b(?:true|false|null)\b/g;
      let pos=0;for(const m of value.matchAll(pattern)){
        paint.append(document.createTextNode(value.slice(pos,m.index)));
        const span=document.createElement('span');span.textContent=m[0];
        span.className=m[0][0]==='"'?(value.slice(m.index+m[0].length).trimStart().startsWith(':')?'json-key':'json-string'):'json-literal';
        paint.append(span);pos=m.index+m[0].length;
      }
      paint.append(document.createTextNode(value.slice(pos)+'\n'));
    }
    scroll();
  }
  editor.addEventListener('input',render);editor.addEventListener('json-editor-refresh',render);editor.addEventListener('scroll',scroll);render();
}

function confirmOperation(root,message,action){
  const dialog=document.createElement('dialog');
  if(typeof dialog.showModal!=='function')return window.confirm(message);
  dialog.className='operation-dialog';
  const heading=document.createElement('h2'),description=document.createElement('p'),form=document.createElement('form'),cancel=document.createElement('button'),confirm=document.createElement('button');
  heading.id='operation-dialog-title';heading.textContent=({delete:'Smazání vozáku',update:'Aktualizace vozáku',publish:'Změna viditelnosti'})[action]??'Potvrzení operace';
  dialog.setAttribute('aria-labelledby',heading.id);description.id='operation-dialog-description';dialog.setAttribute('aria-describedby',description.id);description.textContent=message;
  form.method='dialog';form.className='dialog-actions';
  cancel.type='submit';cancel.value='cancel';cancel.textContent='Zrušit';cancel.autofocus=true;
  confirm.type='submit';confirm.value='confirm';confirm.textContent=action==='delete'?'Smazat':action==='update'?'Aktualizovat':'Potvrdit';confirm.className=action==='delete'?'control-danger':'control-primary';
  form.append(cancel,confirm);dialog.append(heading,description,form);root.append(dialog);
  return new Promise(resolve=>{
    dialog.addEventListener('close',()=>{const accepted=dialog.returnValue==='confirm';dialog.remove();resolve(accepted);},{once:true});
    try{dialog.showModal();cancel.focus();}catch{dialog.remove();resolve(false);}
  });
}

function withOperationFeedback(root,request){
  const region=document.createElement('div'),loading=document.createElement('div');
  region.className='toast-region admin-toasts';region.setAttribute('role','status');region.setAttribute('aria-live','polite');
  loading.className='admin-operation-loading';loading.hidden=true;loading.textContent='Probíhá operace…';loading.setAttribute('role','status');
  region.setAttribute('aria-relevant','additions text');
  loading.setAttribute('aria-live','polite');
  loading.setAttribute('aria-atomic','true');
  root.append(loading,region);
  let active=0,timer;
  const toast=message=>{
    const item=document.createElement('div');item.className='admin-toast';item.textContent=message;
    region.append(item);setTimeout(()=>item.remove(),4000);
  };
  return async(action,body,options={})=>{
    active++;
    if(active===1)timer=setTimeout(()=>{if(active)loading.hidden=false;},250);
    try{
      const result=await request(action,body);
      if(!options.silent&&action==='import'&&result.status===201&&result.body?.status==='created')toast('Vozák uložen.');
      else if(result.status===200&&['update','publish','delete'].includes(action))toast(action==='delete'?'Vozák odstraněn.':'Změna uložena.');
      return result;
    }finally{
      if(--active===0){clearTimeout(timer);loading.hidden=true;}
    }
  };
}
