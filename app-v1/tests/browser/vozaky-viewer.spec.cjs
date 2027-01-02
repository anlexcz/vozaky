const {test,expect}=require('@playwright/test');
const {execFileSync}=require('node:child_process');
const path=require('node:path');
const root=path.resolve(__dirname,'../..');
test('isolated viewer layout and sticky stop column',async({page})=>{
 const php=process.env.VOZAKY_TEST_PHP||'php';
 const html=execFileSync(php,[path.join(root,'tests/viewer_preview.php')],{encoding:'utf8'});
 await page.setContent(html);
 const region=page.locator('.timetable-scroll');
 await expect(region).toBeVisible();
 const before=await region.evaluate(el=>({width:el.clientWidth,scroll:el.scrollWidth,left:el.querySelector('tbody th').getBoundingClientRect().left}));
 expect(before.scroll).toBeGreaterThan(before.width);
 await region.evaluate(el=>el.scrollLeft=200);
 const after=await region.evaluate(el=>({scroll:el.scrollLeft,left:el.querySelector('tbody th').getBoundingClientRect().left}));
 expect(after.scroll).toBeGreaterThan(0);
 expect(Math.abs(after.left-before.left)).toBeLessThan(2);
 expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
 await expect(page.locator('.mileage-summary')).toBeVisible();
});

test('mileage toggle, collapsed details and session scroll restoration',async({page})=>{
 const php=process.env.VOZAKY_TEST_PHP||'php';
 const html=execFileSync(php,[path.join(root,'tests/viewer_preview.php')],{encoding:'utf8'});
 await page.route('http://viewer.test/**',route=>route.fulfill({contentType:'text/html',body:html}));
 await page.goto('http://viewer.test/');
 const script=path.join(root,'viewer/timetable-scroll.js');
 await page.addScriptTag({path:script});
 const region=page.locator('.timetable-scroll');
 const toggle=page.locator('.timetable-mileage-toggle');
 await expect(toggle).not.toBeChecked();
 await expect(page.locator('.timetable-km').first()).toBeHidden();
 await expect(page.locator('.timetable-mileage-footer')).toBeHidden();
 await toggle.check();
 await expect(page.locator('.timetable-km').first()).toBeVisible();
 await expect(page.locator('.timetable-mileage-footer')).toBeVisible();
 await toggle.uncheck();
 await expect(page.locator('.mileage-summary')).toBeVisible();
 await region.evaluate(el=>el.scrollLeft=200);
 await expect.poll(()=>page.evaluate(()=>Number(sessionStorage.getItem('vozaky:scroll:v1:test-preview')))).toBeGreaterThan(0);
 await page.reload();
 await page.addScriptTag({path:script});
 await expect.poll(()=>region.evaluate(el=>el.scrollLeft)).toBeGreaterThan(0);
 await expect(toggle).not.toBeChecked();
 await expect(page.locator('.timetable-legend')).not.toHaveAttribute('open','');
});

test('catalog return restores filters, month state and scroll',async({page})=>{
 const script=require('node:fs').readFileSync(path.join(root,'viewer/timetable-scroll.js'),'utf8');
 const css=require('node:fs').readFileSync(path.join(root,'admin/admin.css'),'utf8');
 const rows=Array.from({length:60},(_,i)=>'<section class="catalog-day"><h2>Datum '+i+'</h2><ul><li><a href="/2027-01-01/3-'+(i+1)+'">3 / '+(i+1)+'</a></li></ul></section>').join('');
 const catalog='<div class="viewer-catalog"><details class="catalog-filter-panel"><summary>Filtry (1 aktivní)</summary><form><input name="line" value="3"></form></details><details class="catalog-month" open><summary>Leden 2027</summary>'+rows+'</details><details class="catalog-month" open><summary>Prosinec 2026</summary><p>Starší vozáky</p></details></div>';
 const detail='<div class="viewer-detail"><a class="detail-back" href="/">Zpět</a></div>';
 await page.route('http://viewer.test/**',route=>{
   const url=new URL(route.request().url());
   return route.fulfill({contentType:'text/html',body:'<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1"><style>'+css+'</style><main>'+(url.pathname==='/'?catalog:detail)+'</main><script>'+script+'</script>'});
 });
 await page.goto('http://viewer.test/?line=3');
 await page.locator('.catalog-filter-panel summary').click();
 await page.locator('.catalog-month').last().locator('summary').click();
 const link=page.locator('.catalog-day a').nth(30);
 await link.scrollIntoViewIfNeeded();
 const y=await page.evaluate(()=>scrollY);
 expect(y).toBeGreaterThan(0);
 await link.click();
 await expect(page.locator('.detail-back')).toHaveAttribute('href','/?line=3');
 await page.locator('.detail-back').click();
 await expect(page).toHaveURL('http://viewer.test/?line=3');
 await expect(page.locator('.catalog-filter-panel')).toHaveAttribute('open','');
 await expect(page.locator('.catalog-month').last()).not.toHaveAttribute('open','');
 await expect.poll(()=>page.evaluate(()=>scrollY)).toBeGreaterThan(0);
 expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
 await page.goto('http://viewer.test/2027-01-01/3-2');
 await expect(page.locator('.detail-back')).toHaveAttribute('href','/');
});

test('compact timetable geometry and native disclosures',async({page})=>{
 const css=require('node:fs').readFileSync(path.join(root,'viewer/timetable.css'),'utf8');
 await page.setContent('<meta name="viewport" content="width=device-width, initial-scale=1"><style>'+css+'</style><div class="viewer-detail"><div class="timetable-scroll"><table class="timetable"><tbody><tr><th scope="row"><span class="timetable-stop-name">Dlouhý název zastávky</span></th><td class="timetable-filled"><div class="timetable-part"><span class="timetable-times"><span class="timetable-clock timetable-arrival">08:00</span><span class="timetable-clock">08:01</span></span><details class="timetable-extra"><summary aria-label="Pobyt">◷</summary><span class="timetable-dwell">Pobyt 1 min</span></details><details class="timetable-extra"><summary aria-label="Poznámka">ⓘ</summary><span class="timetable-note">Test poznámky</span></details></div></td></tr></tbody></table></div></div>');
 for(const width of [1280,390]){
  await page.setViewportSize({width,height:800});
  await expect(page.locator('.timetable-times')).toHaveCSS('flex-direction','row');
  await expect(page.locator('.timetable-stop-name')).toHaveCSS('white-space','normal');
  await expect(page.locator('.timetable-filled')).toHaveCSS('min-width',width===1280?'56px':'48px');
  await expect(page.locator('.timetable-extra').first()).toHaveCSS('display','inline-block');
  await expect(page.locator('.timetable-dwell')).toBeHidden();
  await page.getByLabel('Pobyt',{exact:true}).focus();
  await page.keyboard.press('Enter');
  await expect(page.locator('.timetable-dwell')).toBeVisible();
  await page.keyboard.press('Enter');
  await expect(page.locator('.timetable-dwell')).toBeHidden();
  expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
 }
});

test('operation ranges progressively collapse independently',async({page})=>{
 const css=require('node:fs').readFileSync(path.join(root,'viewer/timetable.css'),'utf8');
 const block=id=>'<div class="timetable-scroll" id="'+id+'"><table class="timetable"><tbody><tr><th scope="row">Pravidelná A</th><td>05:00</td></tr><tr class="timetable-operation-control" hidden><td colspan="2"><button type="button" class="timetable-operation-toggle" data-operation-range="'+id+'-operation-1" aria-expanded="true">Manipulační úsek (1 zast.)</button></td></tr><tr data-operation-row="'+id+'-operation-1"><th scope="row">Technická B</th><td>05:01</td></tr><tr><th scope="row">Pravidelná C</th><td>05:02</td></tr></tbody></table></div>';
 await page.setContent('<style>'+css+'</style><div class="viewer-detail">'+block('timetable-region')+block('timetable-region-2')+'</div>');
 const rows=page.locator('tr[data-operation-row]');
 const buttons=page.locator('.timetable-operation-toggle');
 await expect(rows.first()).toBeVisible();
 await expect(rows.last()).toBeVisible();
 await expect(buttons.first()).toBeHidden();
 await page.addScriptTag({path:path.join(root,'viewer/timetable-scroll.js')});
 await expect(buttons.first()).toBeVisible();
 await expect(buttons.last()).toBeVisible();
 await expect(rows.first()).toBeHidden();
 await expect(rows.last()).toBeHidden();
 await expect(buttons.first()).toHaveAttribute('aria-expanded','false');
 await expect(buttons.first()).toHaveAttribute('aria-controls','timetable-region-operation-1-row-0');
 await buttons.first().focus();
 await page.keyboard.press('Enter');
 await expect(rows.first()).toBeVisible();
 await expect(rows.last()).toBeHidden();
 await expect(buttons.first()).toHaveAttribute('aria-expanded','true');
 await buttons.last().click();
 await expect(rows.last()).toBeVisible();
 await buttons.first().click();
 await expect(rows.first()).toBeHidden();
 await expect(rows.last()).toBeVisible();
 for(const name of ['Pravidelná A','Pravidelná C']){
  const stops=page.getByRole('rowheader',{name,exact:true});
  await expect(stops).toHaveCount(2);
  await expect(stops.first()).toBeVisible();
  await expect(stops.last()).toBeVisible();
 }
});

test('responsive scope and mileage controls',async({page})=>{
 const fs=require('node:fs');
 const design=fs.readFileSync(path.join(root,'viewer/design.css'),'utf8');
 const css=design+'\n'+fs.readFileSync(path.join(root,'viewer/timetable.css'),'utf8').replace(/^@import[^;]+;/m,'');
 await page.setContent('<meta name="viewport" content="width=device-width, initial-scale=1"><style>'+css+'</style><div class="viewer-detail"><nav class="timetable-scope" aria-label="Rozsah jízdního řádu"><a href="?scope=personal" aria-current="true">Osobní výkon</a><a href="?scope=full">Celý oběh</a></nav><div class="timetable-options"><label><input type="checkbox" class="timetable-mileage-toggle">Zobrazit kilometry v tabulce</label></div><details class="timetable-legend"><summary>Legenda</summary><p>Vysvětlení</p></details></div>');
 for(const width of [1280,390,320]){
  await page.setViewportSize({width,height:800});
  const active=page.getByRole('link',{name:'Osobní výkon'});
  await expect(active).toHaveAttribute('aria-current','true');
  await expect(active).toHaveCSS('border-bottom-width','3px');
  const controls=[active,page.getByRole('link',{name:'Celý oběh'}),page.locator('.timetable-options label'),page.locator('.timetable-legend summary')];
  for(const control of controls){
   await expect(control).toBeVisible();
   const rect=await control.boundingBox();
   expect(rect.height).toBeGreaterThanOrEqual(width<768?44:32);
  }
  expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
  await page.locator('.timetable-mileage-toggle').check();
  await expect(page.locator('.timetable-mileage-toggle')).toBeChecked();
  await page.locator('.timetable-mileage-toggle').uncheck();
  await page.locator('.timetable-legend summary').focus();
  await page.keyboard.press('Enter');
  await expect(page.locator('.timetable-legend')).toHaveAttribute('open','');
  await page.keyboard.press('Enter');
  await expect(page.locator('.timetable-legend')).not.toHaveAttribute('open','');
 }
});
