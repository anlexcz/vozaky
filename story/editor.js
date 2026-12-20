import {HANDOFF,validate,buildModel} from './model.js';
import {render} from './renderer.js';
const $=id=>document.getElementById(id);
let data=null,filename='',photo=null,photoVersion=0,ready=false,renderOK=false;
const canvas=$('canvas'),status=$('status');
const prefsKey='vozaky.story.preferences.v1';
const controls=['own','bp','order','date'];
try{const p=JSON.parse(localStorage.getItem(prefsKey)||'{}');for(const id of controls)if(typeof p[id]==='boolean')$(id).checked=p[id];if(['auto','table','timeline'].includes(p.layoutMode))$('layoutMode').value=p.layoutMode}catch{}
function prefs(){try{localStorage.setItem(prefsKey,JSON.stringify({...Object.fromEntries(controls.map(id=>[id,$(id).checked])),layoutMode:$('layoutMode').value}))}catch{}}
function update(){
 if(!ready)return;
 const m=data?buildModel(data,{own:$('own').checked,bp:$('bp').checked}):null;
 $('manual').hidden=$('timeMode').value!=='manual';
 const manual=$('timeMode').value==='manual'&&$('start').value&&$('end').value?{from:$('start').value,to:$('end').value}:null;
 const result=render(canvas,m,{photo,position:Number($('position').value),date:$('date').checked,order:$('order').checked,mode:$('layoutMode').value,manual});
 renderOK=!!data&&result.ok&&($('timeMode').value!=='manual'||!!manual);
 $('download').disabled=!renderOK;$('share').disabled=!renderOK||typeof navigator.share!=='function'||typeof navigator.canShare!=='function';
 $('summary').textContent=result.message;
 status.textContent=[...(m?.warnings??[]),...($('timeMode').value==='manual'&&!manual?['Zadej oba časy pracovní směny.']:[])].join(' · ');
}
function install(raw,name){validate(raw);data=structuredClone(raw);filename=name||'vozak.json';$('source').textContent=(data.label||filename)+' · '+data.trips.length+' spojů';$('settings').disabled=false;$('photoSettings').disabled=false;update()}
let fileSeq=0;
$('file').onchange=async e=>{const f=e.target.files[0];e.target.value='';if(!f)return;const seq=++fileSeq;try{const value=JSON.parse(await f.text());if(seq===fileSeq)install(value,f.name)}catch(err){if(seq===fileSeq)status.textContent='JSON se nepodařilo otevřít: '+err.message}};
for(const id of [...controls,'layoutMode','timeMode','start','end','position'])$(id).addEventListener('input',()=>{prefs();update()});
$('photo').onchange=async e=>{const f=e.target.files[0];e.target.value='';if(!f)return;const seq=++photoVersion;try{const img=await createImageBitmap(f);if(seq!==photoVersion){img.close();return}photo?.close();photo=img;$('removePhoto').disabled=false;$('positionLabel').hidden=false;update()}catch(err){status.textContent='Fotografii se nepodařilo načíst.'}};
$('removePhoto').onclick=()=>{photoVersion++;photo?.close();photo=null;$('removePhoto').disabled=true;$('positionLabel').hidden=true;update()};
const name=()=>String(data?.date||'story')+'-'+String(data?.label||filename).replace(/[^\p{L}\p{N}-]+/gu,'-').replace(/^-|-$/g,'')+'-story.png';
const blob=()=>new Promise((resolve,reject)=>canvas.toBlob(b=>b?resolve(b):reject(Error('PNG se nepodařilo vytvořit.')),'image/png'));
$('download').onclick=async()=>{if(!renderOK)return;try{const fileName=name(),b=await blob(),url=URL.createObjectURL(b),a=document.createElement('a');a.href=url;a.download=fileName;a.click();setTimeout(()=>URL.revokeObjectURL(url),2000)}catch(e){status.textContent=e.message}};
$('share').onclick=async()=>{if(!renderOK)return;try{const fileName=name(),f=new File([await blob()],fileName,{type:'image/png'});if(!navigator.canShare({files:[f]})){status.textContent='Tento prohlížeč nepodporuje sdílení PNG; použij stažení.';return}await navigator.share({files:[f]})}catch(e){if(e.name!=='AbortError')status.textContent='Sdílení se nezdařilo; použij stažení PNG.'}};
try{const h=sessionStorage.getItem(HANDOFF);sessionStorage.removeItem(HANDOFF);if(h){const saved=JSON.parse(h);install(saved.data,saved.filename)}}catch(e){status.textContent='Přenos vozáku se nezdařil. Otevři JSON ručně.'}
await Promise.allSettled([document.fonts.load('400 120px Bebas'),document.fonts.load('400 34px Inter'),document.fonts.load('700 34px Inter')]);ready=true;update();
