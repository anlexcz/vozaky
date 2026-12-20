import {displayTime,timeRange,abbreviate} from './model.js';
const W=1080,H=1920,red='#ff3636',amber='#d9a441',bg='#101012',white='#f7f7f8';
const face='Inter, system-ui, sans-serif',headline='Bebas, Impact, sans-serif';
const font=(ctx,size,bold=false,family=face)=>ctx.font=(bold?'700 ':'400 ')+size+'px '+family;
function text(ctx,value,x,y,size,color=white,bold=false,family=face){font(ctx,size,bold,family);ctx.fillStyle=color;ctx.fillText(String(value),x,y)}
function fit(ctx,s,x,y,width,size,color=white,bold=false,family=face,min=26){
 while(size>min){font(ctx,size,bold,family);if(ctx.measureText(s).width<=width)break;size--}
 // names are never silently truncated, instead render a second line when required
 font(ctx,size,bold,family);
 if(ctx.measureText(s).width>width)return false;
 text(ctx,s,x,y,size,color,bold,family);return true;
}
function cover(ctx,img,height,pos){
 const scale=Math.max(W/img.width,height/img.height);
 const w=img.width*scale,h=img.height*scale;
 ctx.drawImage(img,(W-w)*pos/100,(height-h)*pos/100,w,h);
 const fade=ctx.createLinearGradient(0,0,0,height);fade.addColorStop(0,'rgba(16,16,18,.48)');fade.addColorStop(.52,'rgba(16,16,18,.50)');fade.addColorStop(1,bg);
 ctx.fillStyle=fade;ctx.fillRect(0,0,W,height);
}
function background(ctx,photo,pos,height){
 ctx.fillStyle=bg;ctx.fillRect(0,0,W,H);
 if(photo)cover(ctx,photo,height,pos);
 else{
  const glow=ctx.createRadialGradient(920,180,5,920,180,690);
  glow.addColorStop(0,'#812126');glow.addColorStop(.36,'#42191c');glow.addColorStop(1,bg);
  ctx.fillStyle=glow;ctx.fillRect(0,0,W,900);
 }
}
function layout(rows,available,ctx){
 const min=68;
 const compact=rows.filter(r=>r.kind!=='stop'||r.required);
 const optional=rows.filter(r=>r.kind==='stop'&&!r.required&&/nádraží|náměstí|andel|anděl|palmovka|divadlo|kobylisy|flor[ae]|lazarská|želivského/i.test(r.name));
 const optionalSet=new Set(optional);
 const preferred=rows.filter(r=>r.kind!=='stop'||r.required||optionalSet.has(r));
 const cap=Math.floor(available/min);
 // One columns first; use two if essential rows cannot fit in one.
 let cols=compact.length<=cap?1:2;
 const capacity=cap*cols;
 if(compact.length>capacity)return {overflow:true,rows:[],columns:cols};
 let chosen=preferred.length<=capacity?preferred:compact;
 if(chosen.length<capacity&&chosen!==preferred){
  const keep=new Set(compact);
  for(const r of optional){if(keep.size>=capacity)break;keep.add(r)}
  chosen=rows.filter(r=>keep.has(r));
 }
 const groups=cols===1?[chosen]:[chosen.slice(0,Math.ceil(chosen.length/2)),chosen.slice(Math.ceil(chosen.length/2))];
 // Do not strand a line-change or BP label alone at the bottom of first column.
 if(groups.length===2&&groups[0].at(-1)?.kind!=='stop')groups[1].unshift(groups[0].pop());
 if(groups.some(g=>g.length>cap))return {overflow:true,rows:[],columns:cols};
 return {groups,rows:chosen,columns:cols,step:Math.min(cols===1?98:84,available/Math.max(1,...groups.map(g=>g.length)))};
}
function drawRow(ctx,r,x,y,width,step,columns){
 const mid=y+step/2;const markerX=x+12,content=x+34,rx=x+width;
 if(r.kind==='gap'){ctx.fillStyle='#48484e';ctx.fillRect(content,mid,width-34,1);if(r.label)text(ctx,r.label,content,mid-10,23,'#aaa');return true}
 if(r.kind==='change'){text(ctx,r.label,content,mid+11,34,red,true);return true}
 if(r.kind==='break'){
  ctx.fillStyle=amber;ctx.fillRect(markerX-3,y+8,6,step-16);
  text(ctx,r.label,content,mid+11,30,amber,true);return true;
 }
 if(r.mark){ctx.fillStyle=red;ctx.fillRect(markerX-8,mid-8,16,16)}
 else{ctx.beginPath();ctx.arc(markerX,mid,r.terminal?7:4,0,Math.PI*2);ctx.fillStyle=r.terminal?red:'#ddd';ctx.fill()}
 const time=timeRange(r.arrival,r.departure);
 const two=columns===2;
 if(two){
  if(!fit(ctx,r.name,content,y+30,width-38,29,white,r.terminal,face,25)&&!fit(ctx,abbreviate(r.name),content,y+30,width-38,28,white,r.terminal,face,24))return false;
  text(ctx,time,content,y+57,26,r.terminal?'#ff8b8b':'#c6c6ce',true);
 }else{
  font(ctx,34,true);const tw=ctx.measureText(time).width;
  if(!fit(ctx,r.name,content,mid+12,width-38-tw-22,34,white,r.terminal,face,27)&&!fit(ctx,abbreviate(r.name),content,mid+12,width-38-tw-22,32,white,r.terminal,face,25))return false;
  ctx.textAlign='right';text(ctx,time,rx,mid+12,34,r.terminal?'#ff8b8b':white,true);ctx.textAlign='left';
 }
 return true;
}
export function render(canvas,model,options={}){
 const ctx=canvas.getContext('2d');ctx.clearRect(0,0,W,H);
 const mandatory=model?.rows.filter(r=>r.kind!=='stop'||r.required).length??0;
 const heroH=mandatory>15?440:520;
 background(ctx,options.photo,options.position??50,heroH+80);
 text(ctx,'A',920,238,120,white,false,headline);
 if(!model){text(ctx,'VOZÁKY',76,280,140,red,false,headline);text(ctx,'Story',76,365,52);text(ctx,'Otevři JSON vozáku',76,530,38,'#aaa');return {ok:false,message:'Otevři JSON pro náhled.'}}
 const line=model.lines.join(' + ')||'—';
 if(!fit(ctx,line,76,398,870,190,red,false,headline,58))return {ok:false,message:'Příliš mnoho linek v hlavičce.'};
 if(options.date!==false&&model.date)text(ctx,model.date.split('-').reverse().join('. '),76,200,34,'#ddd',true);
 let headerY=455;
 const period=options.manual?timeRange(options.manual.from,options.manual.to):timeRange(model.from,model.to);
 text(ctx,period,76,headerY,53,white,true);
 if(options.order!==false&&model.orders.length){const value=model.orders.map(([l,o])=>(model.lines.length>1?l+'/':'')+o.join(', ')).join(' · ');
  if(!fit(ctx,'Pořadí '+value,76,headerY+46,920,29,'#c4c4ca',false,face,22))return {ok:false,message:'Pořadí se nevejdou do hlavičky.'};headerY+=47;}
 const top=Math.max(heroH+20,headerY+42),bottom=1690,available=bottom-top;
 ctx.fillStyle=red;ctx.fillRect(76,top-12,928,3);
 if(model.invalidDuty||!model.rows.length){text(ctx,'Není dostupný výkon.',76,top+90,40,'#ddd');return {ok:false,message:model.invalidDuty?'Neplatné hranice osobního výkonu.':'Vozák neobsahuje zastávky.'}}
 const l=layout(model.rows,available,ctx);
 if(l.overflow){text(ctx,'Příliš dlouhý výkon',76,top+90,44,white,true);text(ctx,'Rozdělení bude doplněno v další etapě.',76,top+148,32,'#aaa');return {ok:false,message:'Výkon se nevejde při zachování čitelnosti; export je vypnut.'}}
 const gap=38,colW=(928-gap*(l.columns-1))/l.columns;
 for(let c=0;c<l.groups.length;c++){
  const group=l.groups[c],x=76+c*(colW+gap);
  ctx.fillStyle='#ff363688';ctx.fillRect(x+10,top+l.step/2,4,Math.max(0,(group.length-1)*l.step));
  for(let i=0;i<group.length;i++)if(!drawRow(ctx,group[i],x,top+i*l.step,colW,l.step,l.columns))return {ok:false,message:'Název zastávky se nevejde; export je vypnut.'};
 }
 return {ok:true,message:'Časová osa · '+l.columns+' '+(l.columns===1?'sloupec':'sloupce')+' · '+l.rows.filter(r=>r.kind==='stop').length+' zastávek'};
}
