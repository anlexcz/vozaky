import {mountImport} from './import.mjs';
import {mountCatalog} from './catalog.mjs';
import {mountDetail} from './detail.mjs';
// The future authenticated HTTP adapter supplies request. No mock login or production endpoint.
export function mountAdmin(root,request){
  if(typeof request!=='function')throw new TypeError('Authenticated request adapter required');
  for(const editor of root.querySelectorAll('#import-editor,#detail-editor')) enhanceJsonEditor(editor);
  const views=[...root.querySelectorAll('[data-view]')];
  function show(name){
    for(const view of views)view.hidden=view.dataset.view!==name;
    for(const button of root.querySelectorAll('nav [data-panel]')){
      if(button.dataset.panel===name||(name==='detail'&&button.dataset.panel==='catalog'))button.setAttribute('aria-current','page');
      else button.removeAttribute('aria-current');
    }
  }
  let catalog;
  const detail=mountDetail(root,request,()=>catalog.refresh());
  catalog=mountCatalog(root,request,id=>{show('detail');detail.open(id);});
  mountImport(root,async(action,body)=>{
    const result=await request(action,body);
    if(action==='import'&&result.status===201)catalog.refresh();
    return result;
  });
  for(const button of root.querySelectorAll('[data-panel]'))button.addEventListener('click',()=>{detail.closeGraphics();show(button.dataset.panel);if(button.dataset.panel==='catalog')catalog.refresh();});
  show('home');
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
