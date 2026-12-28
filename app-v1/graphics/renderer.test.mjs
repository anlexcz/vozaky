import {test} from 'node:test';
import assert from 'node:assert/strict';
import {headerParts} from './renderer.js';
const display=p=>p.map(x=>x.value).join('');
test('line and order share one header with distinct visual roles',()=>{
 const model={lines:['17'],orders:[['17',['32']]]};
 assert.deepEqual(headerParts(model),[{value:'17',role:'line'},{value:'/32',role:'order'}]);
 assert.equal(display(headerParts(model,false)),'17');
});
test('multi-line header retains known line/order pairing, never invents missing order',()=>{
 const model={lines:['10','93'],orders:[['10',['55']]]};
 assert.equal(display(headerParts(model)),'10/55 + 93');
 assert.equal(display(headerParts(model,false)),'10 + 93');
 assert.equal(display(headerParts({lines:['10','93'],orders:[['10',['55','56']],['93',['21']]]})),'10/55, 56 + 93/21');
});

test('long mandatory stop and separate arrival/departure do not force arrow fallback',async()=>{
 const {render}=await import('./renderer.js');
 const {buildModel}=await import('./model.js');
 const a='Nábřeží Kapitána Jaroše';
 const stops=[{name:'A',time:'10:00'},{name:a,arrival:'10:15',time:'10:16'},{name:'B',time:'10:30'}];
 const model=buildModel({version:1,date:'2026-01-01',trips:[{line:'1',stops},{line:'1',stops:[{name:'B',time:'10:40'},{name:a,time:'10:50'},{name:'A',time:'11:00'}]}]});
 const printed=[];
 const ctx=new Proxy({font:'',measureText(s){return {width:String(s).length*Number(this.font.match(/(\d+)px/)?.[1]??30)*.53}},fillText(s){printed.push(String(s))},createRadialGradient(){return {addColorStop(){}}}},{get(t,k){return k in t?t[k]:()=>{}}});
 const result=render({getContext:()=>ctx},model,{mode:'arrows'});
 assert.equal(result.ok,true);
 assert.match(result.message,/Vozák se šipkami/);
 assert.ok(printed.includes('10:15–10:16'));
 assert.ok(printed.some(x=>x.includes('Nábřeží')||x.includes('Nábř.')));
 for(const mode of ['arrows','table','timeline']){
  printed.length=0;
  assert.equal(render({getContext:()=>ctx},model,{mode,showArrivals:false}).ok,true);
  assert.ok(printed.includes('10:16'));
  assert.ok(!printed.some(s=>s.includes('10:15')));
 }
});

test('arrow panels on one line align columns and draw no terminal connectors',async()=>{
 const {render}=await import('./renderer.js');
 const {buildModel}=await import('./model.js');
 const clock=n=>String(Math.floor(n/60)).padStart(2,'0')+':'+String(n%60).padStart(2,'0');
 const trips=Array.from({length:7},(_,i)=>({line:'1',stops:(i%2?['B','A']:['A','B']).map((name,j)=>({name,time:clock(600+i*20+j*10)}))}));
 const model=buildModel({version:1,date:'2026-01-01',trips});
 const printed=new Map(),strokes=[];let path=[];
 const ctx=new Proxy({font:'',measureText(s){return {width:String(s).length*Number(this.font.match(/(\d+)px/)?.[1]??30)*.53}},fillText(s,x){printed.set(String(s),x)},createRadialGradient(){return {addColorStop(){}}},beginPath(){path=[]},moveTo(x,y){path.push([x,y])},lineTo(x,y){path.push([x,y])},stroke(){strokes.push([...path])}},{get(t,k){return k in t?t[k]:()=>{}}});
 assert.match(render({getContext:()=>ctx},model,{mode:'arrows'}).message,/Vozák se šipkami/);
 assert.equal(printed.get('10:00'),printed.get('11:20'));
 assert.equal(printed.get('10:20'),printed.get('11:40'));
 assert.ok(strokes.length>0&&strokes.every(p=>p.every(([x])=>x===p[0][0])));
});

test('post renders 4:5 using shared layout without a photo or duty range',async()=>{
 const {render}=await import('./renderer.js');
 const {buildModel}=await import('./model.js');
 const model=buildModel({version:1,date:'2026-01-01',trips:[{line:'17',order:'32',stops:[{name:'A',time:'10:00'},{name:'B',time:'10:20'}]},{line:'17',order:'32',stops:[{name:'B',time:'10:30'},{name:'A',time:'10:50'}]}]});
 const printed=[];
 const ctx=new Proxy({font:'',measureText(s){return {width:String(s).length*Number(this.font.match(/(\d+)px/)?.[1]??30)*.53}},fillText(s){printed.push(String(s))},drawImage(){throw Error('Post cannot draw photos')},createRadialGradient(){return {addColorStop(){}}}},{get(t,k){return k in t?t[k]:()=>{}}});
 const canvas={width:1080,height:1920,getContext:()=>ctx};
 const result=render(canvas,model,{format:'post',mode:'arrows',photo:{width:10,height:10},manual:{from:'01:00',to:'02:00'}});
 assert.equal(result.ok,true);
 assert.match(result.message,/Vozák se šipkami/);
 assert.equal(canvas.height,1350);assert.equal(canvas.width,1080);
 assert.ok(printed.includes('17')&&printed.includes('/32')&&printed.includes('01. 01. 2026'));
 assert.ok(!printed.includes('10:00–10:50')&&!printed.includes('01:00–02:00'));
 printed.length=0;
 assert.equal(render(canvas,model,{mode:'arrows'}).ok,true);
 assert.equal(canvas.height,1920);
 assert.ok(printed.includes('10:00–10:50'));
});

test('manually shown ordinary stops and their times remain regular in every format and mode',async()=>{
 const {render}=await import('./renderer.js');
 const {buildModel}=await import('./model.js');
 const trips=Array.from({length:4},(_,i)=>({line:'17',stops:(i%2?['Konec','Vybraná','Začátek']:['Začátek','Vybraná','Konec']).map((name,j)=>({name,time:'1'+i+':'+String(j*10).padStart(2,'0')}))}));
 const model=buildModel({version:1,date:'2026-01-01',trips},{stopPreferences:new Map([['17',new Map([['vybraná','show']])]])});
 const printed=[];
 const ctx=new Proxy({font:'',measureText(s){return {width:String(s).length*Number(this.font.match(/(\d+)px/)?.[1]??30)*.53}},fillText(s){printed.push([String(s),this.font])},createRadialGradient(){return {addColorStop(){}}}},{get(t,k){return k in t?t[k]:()=>{}}});
 for(const format of ['story','post'])for(const mode of ['arrows','table','timeline']){
  printed.length=0;
  assert.equal(render({getContext:()=>ctx},model,{mode,format}).ok,true);
  for(const name of ['Vybraná','10:10']){
   const matches=printed.filter(([s])=>s===name);
   assert.ok(matches.length);
   assert.ok(matches.every(([,f])=>f.startsWith('400 ')));
  }
  assert.ok(printed.some(([s,f])=>s==='Začátek'&&f.startsWith('700 ')));
 }
});

test('font preparation requires actual loaded Barlow and Bebas Neue faces',async()=>{
 const {prepareGraphicsFonts}=await import('./renderer.js');const specs=[];
 await prepareGraphicsFonts({async load(spec){specs.push(spec);return [{status:'loaded'}]}});
 assert.deepEqual(specs,['400 32px Barlow','700 32px Barlow','400 100px "Bebas Neue"']);
 await assert.rejects(prepareGraphicsFonts({async load(){return []}}),/font/);
});
test('default mode uses arrows and both formats use Anlex fonts',async()=>{
 const {render}=await import('./renderer.js');const {buildModel}=await import('./model.js');
 const model=buildModel({version:1,date:'2026-01-01',trips:[{line:'1',stops:[{name:'A',time:'10:00'},{name:'B',time:'10:10'}]},{line:'1',stops:[{name:'B',time:'10:20'},{name:'A',time:'10:30'}]}]});
 const printed=[];const ctx=new Proxy({font:'',measureText(s){return {width:String(s).length*Number(this.font.match(/(\d+)px/)?.[1]??30)*.53}},fillText(s){printed.push(this.font)},createRadialGradient(){return {addColorStop(){}}}},{get(t,k){return k in t?t[k]:()=>{}}});
 for(const format of ['story','post']){printed.length=0;const canvas={getContext:()=>ctx};assert.match(render(canvas,model,{format}).message,/Vozák se šipkami/);assert.equal(canvas.width,1080);assert.equal(canvas.height,format==='post'?1350:1920);assert.ok(printed.some(f=>f.includes('Barlow')));assert.ok(printed.some(f=>f.includes('Bebas Neue')));assert.ok(printed.every(f=>!f.includes('Inter')));}
});

test('overflow pages preserve all mandatory rows and number both formats',async()=>{
 const {renderPages}=await import('./renderer.js');
 const rows=Array.from({length:90},(_,i)=>({kind:'stop',name:'Zastávka '+i,arrival:'24:10',departure:'24:10',required:true,essential:true,terminal:true,index:i}));
 rows.splice(20,0,{kind:'break',label:'BP · 15 min'},{kind:'stop',name:'Skrytá',arrival:'24:10',departure:'24:10',hidden:true,required:false},{kind:'stop',name:'Povinná',arrival:'24:10',departure:'24:10',hidden:true,required:true});
 const model={rows,segments:[],lines:['93'],orders:[['93',['55']]],date:'2026-12-31',from:'23:00',to:'30:00',trips:1};
 const create=()=>{const printed=[];const ctx=new Proxy({font:'',measureText(s){return {width:String(s).length*Number(this.font.match(/(\d+)px/)?.[1]??30)*.53}},fillText(s){printed.push(String(s))},createRadialGradient(){return {addColorStop(){}}}},{get(t,k){return k in t?t[k]:()=>{}}});return {printed,getContext:()=>ctx}};
 for(const format of ['story','post']){const pages=renderPages(create,model,{format});assert.ok(pages.length>1);const all=pages.flatMap(p=>p.printed);assert.deepEqual(all.filter(s=>/^Zastávka /.test(s)),rows.filter(r=>r.kind==='stop'&&r.name.startsWith('Zastávka ')).map(r=>r.name));assert.ok(!all.includes('Skrytá'));assert.ok(all.includes('Povinná'));assert.equal(all.filter(s=>s==='BP · 15 min').length,1);pages.forEach((p,i)=>{assert.equal(p.height,format==='post'?1350:1920);assert.ok(p.printed.includes((i+1)+' / '+pages.length));});}
 assert.throws(()=>renderPages(create,{...model,invalidDuty:true}),/výkonu/);
});
