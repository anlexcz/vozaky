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
 assert.ok(printed.some(x=>x.includes('Nábřeží')));
});
