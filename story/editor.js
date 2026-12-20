import {HANDOFF,validate,buildModel} from './model.js';
import {render} from './renderer.js?v=7';
import {PREFS_KEY,decodePreferences,encodePreferences,choose,stopCatalog} from './preferences.js';
const $=id=>document.getElementById(id);
const format=document.body.dataset.format==='post'?'post':'story',isPost=format==='post';
let data=null,filename='',photo=null,photoVersion=0,ready=false,renderOK=false,model=null,pngFile=null,renderVersion=0,encodeTimer=null;
let stopPreferences=new Map();try{stopPreferences=decodePreferences(JSON.parse(localStorage.getItem(PREFS_KEY)||'[]'))}catch{}
const canvas=$('canvas'),status=$('status');
let detail=false;const preview=$('previewFrame').closest('.preview');
function showDetail(value){detail=value;preview.classList.toggle('is-detail',detail);$('previewToggle').setAttribute('aria-pressed',String(detail));$('previewToggle').textContent=detail?'Celé Story':'Detail hlavičky'}
if(!isPost){$('previewToggle').onclick=()=>showDetail(!detail);
$('photoPanel').addEventListener('toggle',()=>{if(photo||!$('photoPanel').open)showDetail($('photoPanel').open&&!!photo)});}
const prefsKey='vozaky.story.preferences.v1';
const controls=['own','bp','order','date','showArrivals'];
try{const p=JSON.parse(localStorage.getItem(prefsKey)||'{}');for(const id of controls)if(typeof p[id]==='boolean')$(id).checked=p[id];if(['auto','table','arrows','timeline'].includes(p.layoutMode))$('layoutMode').value=p.layoutMode}catch{}
function prefs(){try{localStorage.setItem(prefsKey,JSON.stringify({...Object.fromEntries(controls.map(id=>[id,$(id).checked])),layoutMode:$('layoutMode').value}))}catch{}}
function saveStops(){try{localStorage.setItem(PREFS_KEY,JSON.stringify(encodePreferences(stopPreferences)));return true}catch{return false}}
function drawStops(){
 const list=$('stopList');list.replaceChildren();const search=$('stopSearch').value.trim().toLocaleLowerCase('cs');
 for(const group of stopCatalog(model)){
  const visible=group.stops.filter(s=>!search||s.name.toLocaleLowerCase('cs').includes(search));if(!visible.length)continue;
  const h=document.createElement('div');h.className='stop-line';const name=document.createElement('span');name.textContent='Linka '+(group.line||'—');h.append(name);
  const reset=document.createElement('button');reset.type='button';reset.textContent='Obnovit automatiku';reset.disabled=!stopPreferences.has(group.line);reset.onclick=()=>{stopPreferences.delete(group.line);const saved=saveStops();update();drawStops();if(!saved)status.textContent+=' · Nastavení nelze uložit.'};h.append(reset);list.append(h);
  for(const s of visible){const row=document.createElement('label');row.className='stop-row';const title=document.createElement('span');title.className='stop-name';title.textContent=s.name;
   if(s.essential){const hint=document.createElement('small');hint.textContent=s.optional?'Povinné výskyty zůstanou':'Povinná zastávka';title.append(hint)}
   const select=document.createElement('select');select.setAttribute('aria-label',group.line+' – '+s.name);for(const [v,label] of [['auto','Automaticky'],['show','Zobrazit'],['hide','Skrýt']]){const opt=document.createElement('option');opt.value=v;opt.textContent=label;select.append(opt)}
   select.value=stopPreferences.get(group.line)?.get(s.key)??'auto';select.disabled=!s.optional;
   select.onchange=()=>{choose(stopPreferences,group.line,s.name,select.value);const saved=saveStops();update();reset.disabled=!stopPreferences.has(group.line);if(!saved)status.textContent+=' · Nastavení nelze uložit.'};row.append(title,select);list.append(row);
  }
 }
 if(!list.children.length){const p=document.createElement('p');p.className='stop-empty';p.textContent='Žádné zastávky.';list.append(p)}
}
function update(){
 if(!ready)return;
 const m=model=data?buildModel(data,{own:$('own').checked,bp:$('bp').checked,stopPreferences}):null;
 const manualMode=!isPost&&$('timeMode').value==='manual';
 if(!isPost)$('manual').hidden=!manualMode;
 const manual=manualMode&&$('start').value&&$('end').value?{from:$('start').value,to:$('end').value}:null;
 const photoOptions=isPost?{}:{photo,position:Number($('position').value),positionY:Number($('positionY').value),zoom:Number($('zoom').value),shade:Number($('shade').value)};
 const result=render(canvas,m,{format,...photoOptions,date:$('date').checked,order:$('order').checked,showArrivals:$('showArrivals').checked,mode:$('layoutMode').value,manual});
 renderOK=!!data&&result.ok&&(!manualMode||!!manual);
 const seq=++renderVersion;clearTimeout(encodeTimer);pngFile=null;$('download').disabled=true;$('share').disabled=true;
 $('summary').textContent=result.message;
 // Prepare the exact rendered PNG before the click. Web Share remains directly
 // initiated by the user's click instead of waiting for an asynchronous encoder.
 if(renderOK)encodeTimer=setTimeout(()=>canvas.toBlob(b=>{
  if(seq!==renderVersion)return;
  if(!b){status.textContent='PNG se nepodařilo vytvořit.';return}
  pngFile=new File([b],name(),{type:'image/png'});
  $('download').disabled=false;
  try{$('share').disabled=!(typeof navigator.share==='function'&&typeof navigator.canShare==='function'&&navigator.canShare({files:[pngFile]}))}catch{$('share').disabled=true}
 },'image/png'),120);
 status.textContent=[...(m?.warnings??[]),...(manualMode&&!manual?['Zadej oba časy pracovní směny.']:[])].join(' · ');
}
function install(raw,name){validate(raw);data=structuredClone(raw);filename=name||'vozak.json';$('source').textContent=(data.label||filename)+' · '+data.trips.length+' spojů';$('settings').disabled=false;if(!isPost)$('photoSettings').disabled=false;$('stopSettings').disabled=false;update();if(ready)drawStops()}
let fileSeq=0;
$('file').onchange=async e=>{const f=e.target.files[0];e.target.value='';if(!f)return;const seq=++fileSeq;try{const value=JSON.parse(await f.text());if(seq===fileSeq)install(value,f.name)}catch(err){if(seq===fileSeq)status.textContent='JSON se nepodařilo otevřít: '+err.message}};
for(const id of [...controls,'layoutMode',...(!isPost?['timeMode','start','end','position','positionY','zoom','shade']:[])])$(id).addEventListener('input',()=>{prefs();update();if(id==='own'||id==='bp')drawStops()});
$('stopSearch').addEventListener('input',drawStops);
if(!isPost){
$('photo').onchange=async e=>{const f=e.target.files[0];e.target.value='';if(!f)return;const seq=++photoVersion;try{const img=await createImageBitmap(f);if(seq!==photoVersion){img.close();return}photo?.close();photo=img;$('removePhoto').disabled=false;$('positionLabel').hidden=false;showDetail(true);update()}catch(err){status.textContent='Fotografii se nepodařilo načíst.'}};
$('resetPhoto').onclick=()=>{for(const [id,v] of [['position',50],['positionY',50],['zoom',100],['shade',50]])$(id).value=v;update()};
$('removePhoto').onclick=()=>{photoVersion++;photo?.close();photo=null;$('removePhoto').disabled=true;$('positionLabel').hidden=true;showDetail(false);update()};
}
const name=()=>String(data?.date||format)+'-'+String(data?.label||filename).replace(/[^\p{L}\p{N}-]+/gu,'-').replace(/^-|-$/g,'')+'-'+format+'.png';
$('download').onclick=()=>{if(!pngFile||!renderOK)return;try{const url=URL.createObjectURL(pngFile),a=document.createElement('a');a.href=url;a.download=pngFile.name;a.click();setTimeout(()=>URL.revokeObjectURL(url),2000)}catch(e){status.textContent=e.message}};
$('share').onclick=()=>{if(!pngFile||!renderOK)return;try{navigator.share({files:[pngFile]}).catch(e=>{if(e.name!=='AbortError')status.textContent='Sdílení se nezdařilo; použij stažení PNG.'})}catch(e){status.textContent='Sdílení se nezdařilo; použij stažení PNG.'}};
try{const h=sessionStorage.getItem(HANDOFF);sessionStorage.removeItem(HANDOFF);if(h){const saved=JSON.parse(h);install(saved.data,saved.filename)}}catch(e){status.textContent='Přenos vozáku se nezdařil. Otevři JSON ručně.'}
await Promise.allSettled([document.fonts.load('400 120px Bebas'),document.fonts.load('400 34px Inter'),document.fonts.load('700 34px Inter')]);ready=true;update();drawStops();
