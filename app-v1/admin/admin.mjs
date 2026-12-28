import {mountImport} from './import.mjs';
import {mountCatalog} from './catalog.mjs';
import {mountDetail} from './detail.mjs';
// The future authenticated HTTP adapter supplies request. No mock login or production endpoint.
export function mountAdmin(root,request){
  if(typeof request!=='function')throw new TypeError('Authenticated request adapter required');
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
