import {displayTime,timeRange,abbreviate,departureOnly} from './model.js?v=5';
import {planBlocks,selectDistributedRows,emphasizedStop,emphasizedRow} from './layout.js?v=7';
const W=1080,H=1920,red='#ff3636',amber='#d9a441',bg='#101012',white='#f7f7f8';
const face='Barlow, system-ui, sans-serif',headline='"Bebas Neue", Impact, sans-serif';
export async function prepareGraphicsFonts(fonts=globalThis.document?.fonts){
 if(!fonts?.load)throw Error('Fonty grafického generátoru nejsou dostupné.');
 for(const spec of ['400 32px Barlow','700 32px Barlow','400 100px "Bebas Neue"']){
  const loaded=await fonts.load(spec,'Příliš žluťoučký kůň 0123456789');
  if(!loaded.length||loaded.some(f=>f.status!=='loaded'))throw Error('Nepodařilo se načíst font: '+spec);
 }
}
const font=(ctx,size,bold=false,family=face)=>ctx.font=(bold?'700 ':'400 ')+size+'px '+family;
function text(ctx,value,x,y,size,color=white,bold=false,family=face){font(ctx,size,bold,family);ctx.fillStyle=color;ctx.fillText(String(value),x,y)}
function fit(ctx,s,x,y,width,size,color=white,bold=false,family=face,min=26){
 while(size>min){font(ctx,size,bold,family);if(ctx.measureText(s).width<=width)break;size--}
 // names are never silently truncated, instead render a second line when required
 font(ctx,size,bold,family);
 if(ctx.measureText(s).width>width)return false;
 text(ctx,s,x,y,size,color,bold,family);return true;
}
function nameFits(ctx,r,width,primary,minFull,minShort){
 font(ctx,minFull,primary);if(ctx.measureText(r.name).width<=width)return true;
 font(ctx,minShort,primary);return ctx.measureText(abbreviate(r.name)).width<=width;
}
function timelineFits(ctx,r,columns){
 if(r.kind!=='stop'||r.required)return true;
 const primary=emphasizedStop(r);
 if(columns===2)return nameFits(ctx,r,445-38,primary,25,24);
 font(ctx,34,primary);
 return nameFits(ctx,r,928-38-22-ctx.measureText(timeRange(r.arrival,r.departure)).width,primary,27,25);
}
function cover(ctx,img,height,{position=50,positionY=50,zoom=100,shade=50}={}){
 const scale=Math.max(W/img.width,height/img.height)*Math.max(1,zoom/100);
 const w=img.width*scale,h=img.height*scale;
 ctx.save();ctx.beginPath();ctx.rect(0,0,W,height);ctx.clip();
 ctx.drawImage(img,(W-w)*position/100,(height-h)*positionY/100,w,h);
 const fade=ctx.createLinearGradient(0,0,0,height);const alpha=Math.max(.2,Math.min(.8,shade/100));
 fade.addColorStop(0,'rgba(16,16,18,'+alpha+')');fade.addColorStop(.52,'rgba(16,16,18,'+alpha+')');fade.addColorStop(1,bg);
 ctx.fillStyle=fade;ctx.fillRect(0,0,W,height);ctx.restore();
}
function background(ctx,photo,options,height){
 ctx.fillStyle=bg;ctx.fillRect(0,0,W,H);
 if(photo)cover(ctx,photo,height,options);
 else{
  const glow=ctx.createRadialGradient(920,180,5,920,180,690);
  glow.addColorStop(0,'#812126');glow.addColorStop(.36,'#42191c');glow.addColorStop(1,bg);
  ctx.fillStyle=glow;ctx.fillRect(0,0,W,900);
 }
}
function layout(rows,available,ctx){
 const min=68;
 const compact=rows.filter(r=>r.kind!=='stop'||r.required);
 const cap=Math.floor(available/min);
 // One column first; use two if essential rows cannot fit in one.
 let cols=compact.length<=cap?1:2;
 const capacity=cap*cols;
 if(compact.length>capacity)return {overflow:true,rows:[],columns:cols};
 const [chosen]=selectDistributedRows([{rows:rows.map((r,position)=>({...r,position})).filter(r=>timelineFits(ctx,r,cols)),cost:()=>1,line:''}],capacity);
 const groups=cols===1?[chosen]:[chosen.slice(0,Math.ceil(chosen.length/2)),chosen.slice(Math.ceil(chosen.length/2))];
 // Do not strand a line-change or BP label alone at the bottom of first column.
 if(groups.length===2&&groups[0].at(-1)?.kind!=='stop')groups[1].unshift(groups[0].pop());
 if(groups.some(g=>g.length>cap))return {overflow:true,rows:[],columns:cols};
 return {groups,rows:chosen,columns:cols,step:Math.min(cols===1?98:84,available/Math.max(1,...groups.map(g=>g.length)))};
}
function drawRow(ctx,r,x,y,width,step,columns){
 const mid=y+step/2;const markerX=x+12,content=x+34,rx=x+width;
 if(r.kind==='gap'){ctx.fillStyle='#48484e';ctx.fillRect(content,mid,width-34,1);if(r.label)text(ctx,r.label,content,mid-10,23,'#aaa');return true}
 if(r.kind==='change'){return fit(ctx,r.label,content,mid+11,width-38,34,r.event&&r.event!=='chain'?'#bfc0c6':red,true,face,25)}
 if(r.kind==='break'){
  ctx.fillStyle=amber;ctx.fillRect(markerX-3,y+8,6,step-16);
  text(ctx,r.label,content,mid+11,30,amber,true);return true;
 }
 if(r.mark){ctx.fillStyle=r.bpMark?amber:red;ctx.fillRect(markerX-8,mid-8,16,16)}
 else{ctx.beginPath();ctx.arc(markerX,mid,r.terminal?7:4,0,Math.PI*2);ctx.fillStyle=r.bpMark?amber:r.terminal?red:'#ddd';ctx.fill()}
 const time=timeRange(r.arrival,r.departure);
 const two=columns===2,primary=emphasizedStop(r),technical=['departure','return','transfer'].includes(r.section),stopColor=technical?'#A5ABB5':white;
 if(two){
  if(!fit(ctx,r.name,content,y+30,width-38,29,stopColor,primary,face,25)&&!fit(ctx,abbreviate(r.name),content,y+30,width-38,28,stopColor,primary,face,24))return false;
  text(ctx,time,content,y+57,26,technical?stopColor:primary?'#ff8b8b':'#c6c6ce',primary);
 }else{
  font(ctx,34,primary);const tw=ctx.measureText(time).width;
  if(!fit(ctx,r.name,content,mid+12,width-38-tw-22,34,stopColor,primary,face,27)&&!fit(ctx,abbreviate(r.name),content,mid+12,width-38-tw-22,32,stopColor,primary,face,25))return false;
  ctx.textAlign='right';text(ctx,time,rx,mid+12,34,technical?stopColor:primary?'#ff8b8b':white,primary);ctx.textAlign='left';
 }
 return true;
}
const tableWidth=928;
const tableCellHeight=r=>r.cells.some(c=>c&&c.arrival!==c.departure&&c.arrival!=null&&c.departure!=null)?66:44;
const arrowCellHeight=r=>r.stackTimes||r.labelLines?.length>1?70:48;
// Measure before fitting the entire story, so a long stop never forces an
// otherwise valid arrow table to fall back. Keep readable two-line labels.
function arrowLabel(ctx,r){
 const width=276;
 for(const [name,max,min] of [[r.name,30,25],[abbreviate(r.name),28,24]]){
  for(let size=max;size>=min;size--){font(ctx,size,emphasizedRow(r));if(ctx.measureText(name).width<=width)return {labelLines:[name],labelSize:size}}
 }
 for(const name of [r.name,abbreviate(r.name)]){
  const words=name.split(/\s+/);
  for(let size=27;size>=23;size--){
   font(ctx,size,emphasizedRow(r));
   const options=[];
   for(let i=1;i<words.length;i++){
    const a=words.slice(0,i).join(' '),b=words.slice(i).join(' '),aw=ctx.measureText(a).width,bw=ctx.measureText(b).width;
    if(aw<=width&&bw<=width)options.push({labelLines:[a,b],labelSize:size,diff:Math.abs(aw-bw)})
   }
   if(options.length)return options.sort((a,b)=>a.diff-b.diff)[0];
  }
 }
 return null;
}
const tableHeadHeight=(t,line=false)=>t.axis?(line?54:15):57;
const tableHeight=(t,line=false)=>tableHeadHeight(t,line)+t.rows.reduce((n,r)=>n+(t.axis?arrowCellHeight(r):tableCellHeight(r)),0)+18;
const prefixHeight=r=>r.kind==='gap'?36:55;
function blockHeight(b){
 if(b.kind==='table')return b.tables.reduce((n,t,i)=>n+tableHeight(t,b.showLine&&i===0),0)+b.breaks.length*45+14;
 if(b.kind==='transition')return b.rows.reduce((n,r)=>n+prefixHeight(r),0);
 return b.rows.length*68+12;
}
function makePlan(model,mode,available,ctx){
 let blocks=planBlocks(model,mode,'all');
 if(!blocks.some(b=>b.kind==='table'))return null;
 blocks=blocks.map(b=>b.kind==='timeline'?{...b,rows:b.rows.map((r,position)=>({...r,position})).filter(r=>r.kind!=='stop'||r.required||!r.hidden&&timelineFits(ctx,r,1))}:b);
 const gridByLine=new Map();
 for(const b of blocks)if(b.kind==='table')for(const t of b.tables)if(t.axis)gridByLine.set(b.line,Math.max(gridByLine.get(b.line)??0,t.trips.length));
 for(const b of blocks)if(b.kind==='table')for(const t of b.tables)if(t.axis){
  t.gridColumns=gridByLine.get(b.line);
  const prepared=[];
  for(const r of t.rows){const label=arrowLabel(ctx,r);font(ctx,28,true);const stackTimes=r.cells.some(c=>c&&c.arrival!==c.departure&&c.arrival!=null&&c.departure!=null&&ctx.measureText(timeRange(c.arrival,c.departure)).width>(tableWidth-290)/t.gridColumns-27);if(label)prepared.push({...r,...label,stackTimes});else if(r.required)return null}
  t.rows=prepared;
 }else{
  t.rows=t.rows.filter(r=>r.required||nameFits(ctx,r,298,emphasizedRow(r),26,24));
 }

 // Deduct fixed headings and transitions, then allocate remaining space to
 // mandatory and distributed optional stops. Different sections share the budget.
 const panels=[];
 let fixed=0;
 for(const b of blocks){
  if(b.kind==='table'){
   fixed+=b.breaks.length*45+14;
   for(const [i,t] of b.tables.entries()){
    fixed+=tableHeadHeight(t,b.showLine&&(!t.axis||i===0))+18;
    panels.push({target:t,rows:t.rows,cost:t.axis?arrowCellHeight:tableCellHeight,line:b.line});
   }
  }else if(b.kind==='timeline'){
   fixed+=12;
   panels.push({target:b,rows:b.rows,cost:()=>68,line:b.line});
  }else fixed+=blockHeight(b);
 }
 const selected=selectDistributedRows(panels,available-fixed);
 if(!selected)return null;
 for(let i=0;i<panels.length;i++)panels[i].target.rows=selected[i];
 return blocks;
}
function drawTable(ctx,t,x,y,line=''){
 const nameWidth=310,cellWidth=(tableWidth-nameWidth)/t.trips.length;
 const title=(line?line+' · ':'')+'Směr ';
 if(!fit(ctx,title+t.destination,x,y+34,tableWidth,35,white,true,face,28)&&!fit(ctx,title+abbreviate(t.destination),x,y+34,tableWidth,34,white,true,face,26))return false;
 ctx.fillStyle=red;ctx.fillRect(x,y+47,tableWidth,2);
 let rowY=y+tableHeadHeight(t);
 for(const r of t.rows){
  const h=tableCellHeight(r),base=rowY+h/2+10;
  const primary=emphasizedRow(r),hasDuty=r.cells.some(c=>c?.mark),hasBP=r.cells.some(c=>c?.bpMark);
  if(!fit(ctx,r.name,x+(hasDuty||hasBP?20:0),base,nameWidth-(hasDuty||hasBP?28:12),30,primary?white:'#bfc0c6',primary,face,26)&&!fit(ctx,abbreviate(r.name),x+(hasDuty||hasBP?20:0),base,nameWidth-(hasDuty||hasBP?28:12),29,primary?white:'#bfc0c6',primary,face,24))return false;
  if(hasDuty||hasBP){ctx.fillStyle=hasBP?amber:red;ctx.fillRect(x,base-17,12,12)}
  for(let i=0;i<t.trips.length;i++){
   const c=r.cells[i];if(!c)continue;
   const cx=x+nameWidth+i*cellWidth+cellWidth/2,color=c.bpActive?amber:c.terminal||c.mark?white:'#c5c6cb';
   ctx.textAlign='center';
   if(c.arrival!=null&&c.departure!=null&&c.arrival!==c.departure){
    // Full times, stacked with an en dash when a single cell cannot accommodate them.
    const value=timeRange(c.arrival,c.departure);font(ctx,28,true);
    if(ctx.measureText(value).width<=cellWidth-5)text(ctx,value,cx,base,28,color,emphasizedStop(c));
    else{text(ctx,displayTime(c.arrival)+'–',cx,rowY+25,26,color,emphasizedStop(c));text(ctx,displayTime(c.departure),cx,rowY+52,26,color,emphasizedStop(c))}
   }else if(!fit(ctx,timeRange(c.arrival,c.departure),cx,base,cellWidth-4,31,color,!!(c.terminal||c.mark),face,27)){ctx.textAlign='left';return false}
   ctx.textAlign='left';
  }
  ctx.fillStyle='#ffffff08';ctx.fillRect(x,rowY+h-1,tableWidth,1);rowY+=h;
 }
 return true;
}
function drawArrowTable(ctx,t,x,y,line=''){
 const nw=290,cw=(tableWidth-nw)/(t.gridColumns??t.trips.length);
 if(line){text(ctx,line,x,y+34,35,white,true);ctx.fillStyle=red;ctx.fillRect(x,y+44,tableWidth,2)}
 else{ctx.fillStyle='#ffffff18';ctx.fillRect(x,y+2,tableWidth,1)}
 const mids=[];let yy=y+tableHeadHeight(t,!!line);
 for(const r of t.rows){const h=arrowCellHeight(r);mids.push(yy+h/2);yy+=h}
 const railX=i=>x+nw+(i+1)*cw-12;
 const rail=(x1,y1,x2,y2,color,width=3)=>{
  ctx.strokeStyle=color;ctx.lineWidth=width;ctx.beginPath();ctx.moveTo(x1,y1);ctx.lineTo(x2,y2);ctx.stroke();
 };
 for(let i=0;i<t.trips.length;i++){
  const trip=t.trips[i],down=trip.direction==='down',rx=railX(i);
  const cells=t.rows.map((r,j)=>r.cells[i]?j:null).filter(j=>j!==null);
  if(!cells.length)continue;
  for(let k=1;k<cells.length;k++){
   const a=cells[k-1],b=cells[k],color=t.rows[a].cells[i].bpActive&&t.rows[b].cells[i].bpActive?amber:'#ff3636b5';
   rail(rx,mids[a],rx,mids[b],color);
  }
  // One arrowhead between adjacent visible calls, oriented with the real trip.
  if(cells.length>1){
   const k=Math.floor((cells.length-1)/2),m=(mids[cells[k]]+mids[cells[k+1]])/2,d=down?1:-1;
   ctx.fillStyle=red;ctx.beginPath();ctx.moveTo(rx,m+8*d);ctx.lineTo(rx-7,m-5*d);ctx.lineTo(rx+7,m-5*d);ctx.closePath();ctx.fill();
  }
  for(const j of cells){
   const c=t.rows[j].cells[i];ctx.fillStyle=c.bpMark?amber:c.mark?white:red;
   if(c.mark)ctx.fillRect(rx-6,mids[j]-6,12,12);
   else{ctx.beginPath();ctx.arc(rx,mids[j],c.terminal||c.bpMark?5.5:3,0,Math.PI*2);ctx.fill()}
  }

 }
 for(let j=0;j<t.rows.length;j++){
  const r=t.rows[j],base=mids[j]+10;
  const label=r.labelLines??[r.name],size=r.labelSize??30,primary=emphasizedRow(r),color=primary?white:'#bfc0c6';
  if(label.length===1)text(ctx,label[0],x,base,size,color,primary);
  else{const step=size+3;for(let k=0;k<label.length;k++)text(ctx,label[k],x,mids[j]+size*.34+(k-.5)*step,size,color,primary)}
  for(let i=0;i<t.trips.length;i++){
   const c=r.cells[i];if(!c)continue;const cx=x+nw+(i+.5)*cw-8,color=c.bpActive?amber:c.terminal||c.mark?white:'#c5c6cb';
   ctx.textAlign='center';
   if(c.arrival!=null&&c.departure!=null&&c.arrival!==c.departure){
    const value=timeRange(c.arrival,c.departure);font(ctx,28,true);
    if(ctx.measureText(value).width<=cw-27)text(ctx,value,cx,base,28,color,emphasizedStop(c));
    else{text(ctx,displayTime(c.arrival)+'–',cx,mids[j]-5,26,color,emphasizedStop(c));text(ctx,displayTime(c.departure),cx,mids[j]+23,26,color,emphasizedStop(c))}
   }
   else if(!fit(ctx,timeRange(c.arrival,c.departure),cx,base,cw-27,31,color,!!(c.terminal||c.mark),face,27)){ctx.textAlign='left';return false}
   ctx.textAlign='left';
  }
 }
 return true;
}
function drawStructured(ctx,blocks,top){
 let y=top;let count=0;
 for(const b of blocks){
  if(b.kind==='transition'){
   for(const r of b.rows){const h=prefixHeight(r);if(!drawRow(ctx,r,76,y,928,h,1))return false;y+=h}
  }else if(b.kind==='table'){
   for(const [i,t] of b.tables.entries()){const line=b.showLine&&(!t.axis||i===0)?b.line:'';if(!(t.axis?drawArrowTable(ctx,t,76,y,line):drawTable(ctx,t,76,y,line)))return false;y+=tableHeight(t,!!line);count+=t.rows.length}
   for(const r of b.breaks){const label=r.label+' · '+timeRange(r.from,r.to);if(!fit(ctx,label,76,y+32,928,30,amber,true,face,26))return false;y+=45}
   y+=14;
  }else{
   const group=b.rows;
   // Do not draw the rail across a gap or change of line.
   for(let i=0;i<group.length;i++){
    const r=group[i],next=group[i+1];
    if(r.kind==='stop'&&next?.kind==='stop'){ctx.fillStyle=r.bpActive&&next.bpActive?amber:'#ff363688';ctx.fillRect(86,y+34,4,68)}
    if(!drawRow(ctx,r,76,y,928,68,1))return false;y+=68;if(r.kind==='stop')count++;
   }
   y+=12;
  }
 }
 return {count};
}

// A bold transit-style line number with a subordinate order on the same baseline.
// Keep line/order pairs unambiguous when the duty changes line or order.
export function headerParts(model,showOrder=true){
 const orders=new Map(model.orders??[]);
 const lines=model.lines.length?model.lines:['—'];
 return lines.flatMap((line,i)=>[
  ...(i?[{value:' + ',role:'separator'}]:[]),
  {value:String(line),role:'line'},
  ...(showOrder&&orders.get(line)?.length?[{value:'/'+orders.get(line).join(', '),role:'order'}]:[])
 ]);
}
function outlined(ctx,value,x,y,size,color=white,bold=true,photo=false){
 font(ctx,size,bold);
 if(photo){ctx.save();ctx.lineJoin='round';ctx.strokeStyle='#101012';ctx.lineWidth=Math.max(2,size*.046);ctx.strokeText(value,x,y);ctx.restore()}
 ctx.fillStyle=color;ctx.fillText(value,x,y);
}
function drawHeaderNumber(ctx,parts,x,y,width,photo,maxSize=166){
 let size=maxSize;
 const partSize=(p,s)=>p.role==='line'?s:Math.round(s*(p.role==='order'?.61:.42));
 const measure=(s)=>parts.reduce((sum,p)=>{font(ctx,partSize(p,s),true);return sum+ctx.measureText(p.value).width},0);
 while(size>58&&measure(size)>width)size--;
 if(measure(size)>width)return false;
 for(const p of parts){const ps=partSize(p,size);font(ctx,ps,true);const w=ctx.measureText(p.value).width;
  outlined(ctx,p.value,x,y,ps,p.role==='line'?white:'#e6e6e8',true,photo);x+=w}
 return true;
}

export function render(canvas,model,options={}){
 const post=options.format==='post',height=post?1350:H;
 if(canvas.width!==W)canvas.width=W;
 if(canvas.height!==height)canvas.height=height;
 const ctx=canvas.getContext('2d');ctx.clearRect(0,0,W,height);
 if(model&&options.showArrivals===false)model=departureOnly(model);
 let top,bottom;
 if(post){
  // Flat, compact 4:5 card; never render a photo or the shift time.
  ctx.fillStyle=bg;ctx.fillRect(0,0,W,height);
  text(ctx,'A',920,150,94,white,false,headline);
  if(!model){text(ctx,'VOZÁKY',76,142,100,red,false,headline);text(ctx,'Otevři JSON vozáku',76,220,38,'#aaa');return {ok:false,message:'Otevři JSON pro náhled.'}}
  if(!drawHeaderNumber(ctx,headerParts(model,options.order!==false),76,139,805,false,104))return {ok:false,message:'Linky a pořadí se nevejdou do hlavičky.'};
  if(options.date!==false&&model.date)text(ctx,model.date.split('-').reverse().join('. '),76,188,32,'#ddd',true);
  top=222;bottom=height-60;
 }else{
  const mandatory=model?.rows.filter(r=>r.kind!=='stop'||r.required).length??0;
  const compactHeader=mandatory>15||model?.trips>6;
  const heroH=compactHeader?455:mandatory<=8?555:500;
  const shift=compactHeader?-12:mandatory<=8?55:20;
  background(ctx,options.photo,options,heroH+45);
  text(ctx,'A',920,238+shift/2,120,white,false,headline);
  if(!model){text(ctx,'VOZÁKY',76,280,140,red,false,headline);text(ctx,'Story',76,365,52);text(ctx,'Otevři JSON vozáku',76,530,38,'#aaa');return {ok:false,message:'Otevři JSON pro náhled.'}}
  const baseline=335+shift;
  if(!drawHeaderNumber(ctx,headerParts(model,options.order!==false),76,baseline,830,!!options.photo))return {ok:false,message:'Linky a pořadí se nevejdou do hlavičky.'};
  const period=options.manual?timeRange(options.manual.from,options.manual.to):timeRange(model.from,model.to);
  const metaY=baseline+61;
  outlined(ctx,period,76,metaY,42,white,true,!!options.photo);
  if(options.date!==false&&model.date){
   const date=model.date.split('-').reverse().join('. ');
   font(ctx,42,true);const px=76+ctx.measureText(period).width+29;
   outlined(ctx,'·  '+date,px,metaY,32,'#e6e6e8',true,!!options.photo);
  }
  top=Math.max(heroH+20,metaY+42);bottom=1690;
 }
 const available=bottom-top;
 ctx.fillStyle=red;ctx.fillRect(76,top-12,928,3);
 if(model.invalidDuty||!model.rows.length){text(ctx,'Není dostupný výkon.',76,top+90,40,'#ddd');return {ok:false,message:model.invalidDuty?'Neplatné hranice osobního výkonu.':'Vozák neobsahuje zastávky.'}}
 if(options.pageCount>1){ctx.textAlign='right';text(ctx,options.pageNumber+' / '+options.pageCount,1004,height-25,28,'#bfc0c6',true);ctx.textAlign='left';}
 const mode=options.mode??'arrows';
 if(mode!=='timeline'){
  const blocks=makePlan(model,mode,available,ctx);
  if(blocks){
   const drawn=drawStructured(ctx,blocks,top);
   if(drawn){const hybrid=blocks.some(b=>b.kind==='timeline');return {ok:true,message:(mode==='arrows'?(hybrid?'Šipky + časová osa':'Vozák se šipkami'):(hybrid?'Kombinované rozvržení':'Grafický vozák'))+' · '+drawn.count+' řádků'}}
   // Retry as a clean timeline below if a wide name cannot fit the table.
   return render(canvas,model,{...options,mode:'timeline',fallback:true});
  }
 }
 const l=layout(model.rows,available,ctx);
 if(l.overflow){text(ctx,'Příliš dlouhý výkon',76,top+90,44,white,true);text(ctx,'Rozdělení bude doplněno v další etapě.',76,top+148,32,'#aaa');return {ok:false,message:'Výkon se nevejde při zachování čitelnosti; export je vypnut.'}}
 const gap=38,colW=(928-gap*(l.columns-1))/l.columns;
 for(let c=0;c<l.groups.length;c++){
  const group=l.groups[c],x=76+c*(colW+gap);
  for(let i=0;i<group.length;i++){const r=group[i],next=group[i+1];if(r.kind==='stop'&&next?.kind==='stop'){ctx.fillStyle=r.bpActive&&next.bpActive?amber:'#ff363688';ctx.fillRect(x+10,top+(i+.5)*l.step,4,l.step)}if(!drawRow(ctx,r,x,top+i*l.step,colW,l.step,l.columns))return {ok:false,message:'Název zastávky se nevejde; export je vypnut.'}}
 }
 return {ok:true,message:(mode==='table'||mode==='arrows'||options.fallback?'Grafický vozák nelze bezpečně sestavit; použita časová osa':'Časová osa')+' · '+l.columns+' '+(l.columns===1?'sloupec':'sloupce')+' · '+l.rows.filter(r=>r.kind==='stop').length+' zastávek'};
}

// Render a complete batch or throw; callers must not publish partial results.
// First try the preferred structured layout, then paginate chronological rows.
export function renderPages(createCanvas,model,options={}){
 const attempt=(m,o)=>{const canvas=createCanvas();return {canvas,...render(canvas,m,o)}};
 const first=attempt(model,options);
 if(first.ok)return [first.canvas];
 if(!model||model.invalidDuty||!model.rows.length)throw Error(first.message);
 const groups=[];let pending=[];
 for(const row of model.rows){
  if(row.kind==='stop'&&row.hidden&&!row.required)continue;
  if(row.kind==='stop'){groups.push([...pending,row]);pending=[];}
  else if(row.kind==='break'||row.event){if(groups.length)groups.at(-1).push(row);else pending.push(row);}
  else pending.push(row);
 }
 if(pending.length){if(!groups.length)throw Error(first.message);groups.at(-1).push(...pending);}
 const slice=rows=>({...model,rows:rows.map(r=>r.kind==='stop'?{...r,required:true,hidden:false}:r),segments:[],trips:0});
 const pages=[];let current=[];
 for(const group of groups){
  const candidate=[...current,...group];
  if(attempt(slice(candidate),{...options,mode:'timeline'}).ok){current=candidate;continue;}
  if(!current.length)throw Error('Povinný blok se nevejde na obrázek.');
  pages.push(current);current=group;
  if(!attempt(slice(current),{...options,mode:'timeline'}).ok)throw Error('Povinný blok se nevejde na obrázek.');
 }
 if(current.length)pages.push(current);
 return pages.map((rows,i)=>{const result=attempt(slice(rows),{...options,mode:'timeline',pageNumber:i+1,pageCount:pages.length});if(!result.ok)throw Error(result.message);return result.canvas;});
}
