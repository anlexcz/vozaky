const {test, expect} = require('@playwright/test');
const fs = require('node:fs');
const {randomInt, randomUUID} = require('node:crypto');
const path = require('node:path');
const base = 'http://vozaky.local';
const fixture = path.join(__dirname, '../fixtures/05-bp-deleny.json');
const data = JSON.parse(fs.readFileSync(fixture,'utf8'));
// Keep all relative times intact; use a separate order for this test.
data.order = randomInt(1000000000, 2000000000);
// Ordinary intermediate stop, unlike the fixture's duty/BP boundaries.
data.trips[0].stops.splice(1,0,{name:'Mezilehlá',time:'10:05',km:0.5});
const payload = (d) => ({name:'test.json',mimeType:'application/json',buffer:Buffer.from(JSON.stringify(d))});
const identity = {date:data.date,line:data.trips[0].line,order:data.order};
const query = new URLSearchParams({api:'1',action:'detail',...identity});
async function login(page) {
  const username = process.env.VOZAKY_TEST_USERNAME;
  const password = process.env.VOZAKY_TEST_PASSWORD;
  if (!username || !password) throw new Error('Set VOZAKY_TEST_USERNAME and VOZAKY_TEST_PASSWORD locally.');
  await page.goto(base+'/?login=1');
  await page.getByLabel('Uživatelské jméno').fill(username);
  await page.getByLabel('Heslo',{exact:true}).fill(password);
  await page.getByRole('button',{name:'Přihlásit',exact:true}).click();
  await page.goto(base+'/admin');
  await expect(page.locator('#admin-root')).toBeVisible();
}
test('authentication boundary', async ({page}) => {
  for (const route of ['/admin','/storage/test.json','/config/production.php','/src/web.php','/vendor/autoload.php','/unknown','/2026-02-30','/2026-12-31/2147483648-1']) {
    expect((await page.request.get(base+route)).status(),route).toBe(404);
  }
  await page.goto(base+'/?login=1');
  await expect(page.getByRole('heading',{name:'Přihlášení'})).toBeVisible();
  expect((await page.request.get(base+'/?'+query)).status()).toBe(401);
  expect((await page.request.get(base+'/?'+new URLSearchParams({api:'1',action:'graphics',...identity}))).status()).toBe(401);
  expect((await page.request.post(base+'/?api=1&action=delete',{data:identity})).status()).toBe(401);
  const denied = await page.request.post(base+'/',{form:{action:'login',username:'invalid',password:'invalid'}});
  expect(denied.status()).toBe(403);
  await login(page);
  const cookie = (await page.context().cookies()).find(c=>c.name==='vozaky_session');
  expect(cookie).toBeTruthy();
  expect(cookie.httpOnly).toBe(true);
  expect(cookie.sameSite).toBe('Strict');
  expect(cookie.domain).toBe('vozaky.local');
  await page.locator('.top .site-account summary').click();
  await page.locator('.top .site-account').getByRole('button',{name:'Odhlásit se',exact:true}).click();
  await expect(page.getByRole('heading',{name:'Přehled vozáků'})).toBeVisible();
  expect((await page.request.get(base+'/?'+query)).status()).toBe(401);
  const replay = await page.request.get(base+'/?'+query,{headers:{Cookie:'vozaky_session='+cookie.value}});
  expect(replay.status()).toBe(401);
});
async function checkResponsive(page) {
  const original=page.viewportSize();
  try {
    for(const width of [360,412,768,1024,1280,1920]){
      await page.setViewportSize({width,height:900});
      await expect.poll(()=>page.evaluate(()=>document.documentElement.scrollWidth-document.documentElement.clientWidth),{message:'Page overflow at '+width+'px'}).toBeLessThanOrEqual(1);
    }
  } finally {if(original)await page.setViewportSize(original);}
}
test('responsive public and admin shells',async ({page})=>{
  await page.goto(base+'/?login=1');
  await expect(page.getByRole('heading',{name:'Přihlášení'})).toBeVisible();
  await checkResponsive(page);
  await page.goto(base+'/');
  await checkResponsive(page);
  await login(page);
  await checkResponsive(page);
  await page.getByRole('button',{name:'Import JSON',exact:true}).click();
  await page.locator('#import-new').click();
  await expect(page.locator('#import-editor')).toBeVisible();
  await checkResponsive(page);
});
test('admin lifecycle', async ({page}) => {
  await login(page);
  const existing = await page.request.get(base+'/?'+query);
  expect(existing.status(), 'Test identity must not already exist').toBe(404);
  const dialog=page.locator('dialog.operation-dialog');
  const row = page.locator('#catalog-rows tr').filter({has:page.locator('td[data-label="Pořadí"]').filter({hasText:new RegExp('^'+identity.order+'$')})});
  try {
    await page.getByRole('button',{name:'Import JSON',exact:true}).click();
    await page.locator('#import-file').setInputFiles(payload({}));
    await expect(page.locator('#import-status')).toHaveText('Import nelze provést.');
    await expect(page.getByRole('link',{name:'Specifikace JSON 1.0'}).first()).toBeVisible();
    await page.locator('#import-new').click();
    await expect(page.locator('#import-editor')).toHaveValue(/"version"/);
    await expect(page.locator('.json-editor-paint').first()).toContainText('version');
    await page.locator('#import-editor').fill(' '.repeat(200001));
    await expect(page.locator('.json-editor-wrap').first()).toHaveClass(/json-editor-plain/);
    await page.locator('#import-editor').fill(JSON.stringify(data));
    await expect(page.locator('.json-editor-wrap').first()).not.toHaveClass(/json-editor-plain/);
    await page.locator('#import-check').click();
    await expect(page.locator('#import-confirm')).toBeEnabled();
    await page.locator('#import-confirm').click();
    await expect(page.locator('#import-status')).toHaveText('Vozák uložen.');
    await page.locator('#import-file').setInputFiles([]);
    await page.locator('#import-file').setInputFiles(payload(data));
    await expect(page.locator('#import-status')).toContainText('Vozák již existuje');
    await page.getByRole('button',{name:'Vozáky',exact:true}).click();
    await expect(row).toContainText('Neveřejný');
    const detailUrl = base+'/'+identity.date+'/'+identity.line+'-'+identity.order;
    const guest = await page.context().browser().newContext();
    try {
      expect((await guest.request.get(detailUrl)).status()).toBe(404);
      const adminView = await page.request.get(detailUrl);
      expect(adminView.status()).toBe(200);
      expect(await adminView.text()).toContain('mileage-summary');
      const dayView=await page.request.get(base+'/'+identity.date);
      expect(dayView.status()).toBe(200);
      expect(await dayView.text()).toContain('Kilometry za celý provozní den');
      const catalogue = await page.request.get(base+'/?date='+identity.date+'&order='+identity.order);
      expect(await catalogue.text()).toContain('href="/'+identity.date+'/'+identity.line+'-'+identity.order+'"');
    } finally { await guest.close(); }

    await row.getByRole('button',{name:/Otevřít vozák/}).click();
    await expect(page.locator('#detail-publish')).toHaveText('Zveřejnit vozák');
    // VZ-04: real browser, real fonts, canvas and PNG download.
    const graphicsRoute=url=>url.searchParams.get('api')==='1'&&url.searchParams.get('action')==='graphics';
    await page.route(graphicsRoute,route=>route.fulfill({status:500,contentType:'application/json',body:'{}'}));
    await page.locator('#detail-graphics').click();
    await expect(page.locator('[data-view=graphics]')).toBeVisible();
    await expect(page.locator('[data-view=detail]')).toBeHidden();
    await expect(page.locator('#graphics-retry')).toBeVisible();
    await page.unroute(graphicsRoute);
    let releaseGraphics;
    const graphicsGate=new Promise(resolve=>{releaseGraphics=resolve;});
    await page.route(graphicsRoute,async route=>{await graphicsGate;await route.fulfill({status:500,contentType:'application/json',body:'{}'});});
    try {
      await page.locator('#graphics-retry').click();
      await expect(page.locator('#graphics-loading')).toBeVisible();
      await page.locator('#graphics-back').click();
      await expect(page.locator('[data-view=detail]')).toBeVisible();
      releaseGraphics();
      await expect(page.locator('#graphics-panel')).toBeHidden();
    } finally {releaseGraphics();await page.unroute(graphicsRoute);}
    await page.locator('#detail-graphics').click();
    const canvas=page.locator('#graphics-preview canvas').first();
    await expect(canvas).toBeVisible({timeout:20000});
    await expect(canvas).toHaveAttribute('width','1080');
    await expect(canvas).toHaveAttribute('height','1920');
    await checkResponsive(page);
    await page.locator('#graphics-format').selectOption('post');
    await expect(canvas).toHaveAttribute('height','1350');
    await expect(page.locator('#graphics-photo-panel')).toBeHidden();
    await page.locator('#graphics-scope').selectOption('all');
    await page.locator('#graphics-mode').selectOption('timeline');
    await page.locator('#graphics-stops summary').click();
    const optionalStop=page.locator('#graphics-stop-list select:not(:disabled)').first();
    await expect(optionalStop).toBeVisible();
    const stopIdentity=await optionalStop.evaluate(el=>({line:el.dataset.line,key:el.dataset.stopKey}));
    const selector=await page.evaluate(id=>'#graphics-stop-list select[data-line='+CSS.escape(id.line)+'][data-stop-key='+CSS.escape(id.key)+']',stopIdentity);
    const preference=page.locator(selector);
    await expect(preference).toHaveCount(1);
    await preference.focus();
    await preference.selectOption('show');
    await expect(preference).toBeFocused();
    await expect(preference).toHaveValue('show');
    await page.locator('#graphics-back').click();
    await page.locator('#detail-graphics').click();
    await expect(canvas).toBeVisible();
    await page.locator('#graphics-format').selectOption('post');
    await page.locator('#graphics-scope').selectOption('all');
    await page.locator('#graphics-mode').selectOption('timeline');
    if(!(await page.locator('#graphics-stops').evaluate(el=>el.open)))await page.locator('#graphics-stops summary').click();
    await expect(preference).toHaveValue('show');
    await preference.selectOption('auto');
    await expect(preference).toHaveValue('auto');
    await page.locator('#graphics-stops summary').click();
    await expect(canvas).toBeVisible();
    const sections=page.locator('#graphics-preview > section');
    await expect(sections.first()).toBeVisible();
    const count=await sections.count();
    expect(count).toBeGreaterThan(0);
    await expect(page.locator('#graphics-preview > section:visible')).toHaveCount(1);
    if(count>1){
      await expect(page.locator('#graphics-pagination')).toBeVisible();
      await expect(page.locator('#graphics-prev')).toBeDisabled();
      await page.locator('#graphics-next').click();
      await expect(page.locator('#graphics-page-number')).toHaveText('2 / '+count);
      await expect(sections.nth(1)).toBeVisible();
      await expect(sections.first()).toBeHidden();
      await expect(page.locator('#graphics-download-all')).toBeEnabled();
      const downloads=[];
      const collect=download=>downloads.push(download);
      page.on('download',collect);
      try {
        await page.locator('#graphics-download-all').click();
        await expect.poll(()=>downloads.length,{timeout:20000}).toBe(count);
        expect(new Set(downloads.map(d=>d.suggestedFilename())).size).toBe(count);
        for(const d of downloads){
          const bytes=fs.readFileSync(await d.path());
          expect(bytes.subarray(0,8).toString('hex')).toBe('89504e470d0a1a0a');
        }
      } finally {page.off('download',collect);}
      await page.locator('#graphics-prev').click();
      await expect(sections.first()).toBeVisible();
    }else{
      await expect(page.locator('#graphics-pagination')).toBeHidden();
      await expect(page.locator('#graphics-download-all')).toBeHidden();
    }
    const downloadButton=page.locator('#graphics-preview').getByRole('button',{name:/Stáhnout PNG/}).first();
    await expect(downloadButton).toBeEnabled();
    const [download]=await Promise.all([page.waitForEvent('download'),downloadButton.click()]);
    expect(download.suggestedFilename()).toMatch(/-post(?:-\d+)?\.png$/);
    const png=fs.readFileSync(await download.path());
    expect(png.subarray(0,8).toString('hex')).toBe('89504e470d0a1a0a');
    expect(png.readUInt32BE(16)).toBe(1080);
    expect(png.readUInt32BE(20)).toBe(1350);
    await page.locator('#graphics-format').selectOption('story');
    await expect(page.locator('#graphics-photo-panel')).toBeVisible();
    await page.locator('#graphics-photo').setInputFiles({name:'test.png',mimeType:'image/png',buffer:png});
    await expect(page.locator('#graphics-photo-status')).toHaveText('Fotografie načtena.');
    await page.locator('#graphics-format').selectOption('post');
    await expect(page.locator('#graphics-photo-panel')).toBeHidden();
    await expect(canvas).toHaveAttribute('height','1350');
    await page.locator('#graphics-format').selectOption('story');
    await expect(page.locator('#graphics-photo-status')).toHaveText('Fotografie načtena.');
    await page.locator('#graphics-photo').setInputFiles({name:'invalid.txt',mimeType:'text/plain',buffer:Buffer.from('invalid')});
    await expect(page.locator('#graphics-photo-status')).toHaveText('Použij JPEG, PNG nebo WebP do 20 MB.');
    await page.locator('#graphics-photo').setInputFiles({name:'broken.png',mimeType:'image/png',buffer:Buffer.from('invalid')});
    await expect(page.locator('#graphics-photo-status')).toHaveText('Fotografii nelze načíst nebo je příliš velká.');
    await page.locator('#graphics-photo').setInputFiles({name:'large.png',mimeType:'image/png',buffer:Buffer.alloc(20*1024*1024+1)});
    await expect(page.locator('#graphics-photo-status')).toHaveText('Použij JPEG, PNG nebo WebP do 20 MB.');
    await page.locator('#graphics-photo').setInputFiles({name:'test.png',mimeType:'image/png',buffer:png});
    await expect(page.locator('#graphics-photo-status')).toHaveText('Fotografie načtena.');
    await page.locator('#graphics-photo-clear').click();
    await expect(page.locator('#graphics-photo-status')).toHaveText('');
    await page.locator('#graphics-back').click();
    await expect(page.locator('[data-view=detail]')).toBeVisible();
    await expect(page.locator('[data-view=graphics]')).toBeHidden();
    await expect(page.locator('#graphics-preview canvas')).toHaveCount(0);
    await expect(page.locator('#graphics-stop-list')).toBeEmpty();
    await page.getByRole('button',{name:/Zpět na katalog/}).click();
    await row.getByRole('button',{name:/Otevřít vozák/}).click();
    await expect(page.locator('#detail-publish')).toBeEnabled();
    await page.locator('#detail-publish').click();
    await expect(dialog).toBeVisible();
    await expect(dialog.getByRole('button',{name:'Zrušit'})).toBeFocused();
    await dialog.getByRole('button',{name:'Zrušit'}).click();
    await expect(dialog).toHaveCount(0);
    await expect(page.locator('#detail-publish')).toHaveText('Zveřejnit vozák');
    await page.locator('#detail-publish').click();
    await dialog.getByRole('button',{name:'Potvrdit'}).click();
    await expect(page.locator('#graphics-panel')).toBeHidden();
    await expect(page.locator('#detail-publish')).toHaveText('Skrýt vozák');
    const publicContext = await page.context().browser().newContext();
    try {
      const publicView = await publicContext.request.get(detailUrl);
      expect(publicView.status()).toBe(200);
      const html = await publicView.text();
      expect(html).toContain('timetable-scroll');
      expect(html).toContain('timetable-legend');
      expect(html).not.toContain('mileage-summary');
      expect(html).not.toContain('state-personal');
      expect(html).not.toContain('state-break');
      expect(await (await publicContext.request.get(base+'/'+identity.date)).text()).not.toContain('Kilometry za celý provozní den');
      expect(publicView.headers()['cache-control']).toContain('no-store');
    } finally { await publicContext.close(); }

    await expect(page.locator('#detail-publish')).toBeEnabled();
    await page.locator('#detail-edit').click();
    await expect(page.locator('#detail-editor')).toBeVisible();
    await page.locator('#detail-editor').fill(JSON.stringify({...data,note:'Playwright update'}));
    await expect(page.locator('#detail-update')).toBeDisabled();
    await page.locator('#detail-check').click();
    await expect(page.locator('#detail-update')).toBeEnabled();
    await page.locator('#detail-update').click();
    await dialog.getByRole('button',{name:'Aktualizovat'}).click();
    await expect(page.locator('#detail-status')).toHaveText('Změna uložena.');
    expect(await (await page.request.get(detailUrl)).text()).toContain('Playwright update');
    const [jsonDownload]=await Promise.all([page.waitForEvent('download'),page.locator('#detail-export').click()]);
    expect(JSON.parse(fs.readFileSync(await jsonDownload.path(),'utf8')).note).toBe('Playwright update');
    const anonymous=await page.context().browser().newContext();
    try {expect(await (await anonymous.request.get(detailUrl)).text()).not.toContain('Playwright update');}
    finally {await anonymous.close();}
    await expect(page.locator('#detail-publish')).toHaveText('Skrýt vozák');
    await page.locator('#detail-publish').click();
    await dialog.getByRole('button',{name:'Potvrdit'}).click();
    await expect(page.locator('#detail-publish')).toHaveText('Zveřejnit vozák');
    await expect(page.locator('#detail-publish')).toBeEnabled();
    const csrf = await page.locator('meta[name=csrf]').getAttribute('content');
    const denied = await page.request.post(base+'/?api=1&action=delete',{headers:{Origin:base},data:identity});
    expect(denied.status()).toBe(403);
    const stale = await page.request.post(base+'/?api=1&action=publish',{headers:{Origin:base,'X-CSRF-Token':csrf},data:{...identity,public:true,hash:'0'.repeat(64)}});
    expect(stale.status()).toBe(409);
    await page.locator('#detail-delete').click();
    await dialog.getByRole('button',{name:'Smazat'}).click();
    await expect(page.locator('#detail-status')).toHaveText('Vozák odstraněn.');
    await page.getByRole('button',{name:'Vozáky',exact:true}).click();
    await expect(row).toHaveCount(0);
    expect((await page.request.get(base+'/?'+query)).status()).toBe(404);
  } finally {
    const r = await page.request.get(base+'/?'+query);
    if(r.status()===200){
      const csrf = await page.locator('meta[name=csrf]').getAttribute('content');
      const {hash}=await r.json();
      const cleanup=await page.request.post(base+'/?api=1&action=delete',{headers:{Origin:base,'X-CSRF-Token':csrf},data:{...identity,hash}});
      expect(cleanup.status()).toBe(200);
    }
  }
});

test('login limiter isolates unknown accounts and logout invalidates cookie', async ({page}) => {
  await page.goto(base+'/?login=1');
  const csrf = await page.locator('input[name=csrf]').getAttribute('value');
  const unknownAccount = '__vozaky_test_'+randomUUID();
  const attempt = () => page.request.post(base+'/', {
    headers:{Origin:base}, maxRedirects:0,
    form:{action:'login',csrf,username:unknownAccount,password:'invalid'}
  });
  for(let i=0;i<10;i++) {
    const response=await attempt();
    expect([200,429]).toContain(response.status());
  }
  expect((await attempt()).status()).toBe(429);
  await login(page);
  const old=(await page.context().cookies()).find(c=>c.name==='vozaky_session');
  const token=await page.locator('meta[name=csrf]').getAttribute('content');
  expect((await page.request.post(base+'/',{headers:{Origin:base},form:{action:'logout',csrf:'wrong'},maxRedirects:0})).status()).toBe(403);
  expect((await page.request.post(base+'/',{headers:{Origin:base},form:{action:'logout',csrf:token},maxRedirects:0})).status()).toBe(303);
  const replay=await page.request.get(base+'/?'+query,{headers:{Cookie:'vozaky_session='+old.value}});
  expect(replay.status()).toBe(401);
});

test('local fonts actually load', async ({page}) => {
  await page.goto(base+'/');
  const loaded=await page.evaluate(async()=>{
    const faces=await Promise.all(['400 16px Barlow','600 16px Barlow','700 16px Barlow','400 32px "Bebas Neue"'].map(f=>document.fonts.load(f,'Příliš žluťoučký kůň')));
    return faces.every(group=>group.length>0 && group.every(face=>face.status==='loaded'));
  });
  expect(loaded).toBe(true);
});

test('administration landing page and navigation', async ({page}) => {
  await login(page);
  await expect(page.locator('.site-desktop')).toHaveCount(1);
  await expect(page.locator('.site-mobile')).toHaveCount(1);
  await expect(page.locator('.site-account')).toHaveCount(1);
  await expect(page.locator('#admin-root .site-nav, #admin-root .site-account')).toHaveCount(0);
  for (const nav of ['.site-desktop','.site-mobile']) {
    await expect(page.locator(nav+' a[aria-current="page"]')).toHaveCount(1);
    await expect(page.locator(nav+' a[aria-current="page"]')).toHaveAttribute('href','/admin');
    await expect(page.locator(nav+' a[href="https://tramstats.anlex.cz/"]')).toHaveCount(1);
  }
  await expect(page.getByRole('heading',{name:'Správa vozáků'})).toBeVisible();
  await expect(page.locator('[data-view=catalog]')).toBeHidden();
  await page.getByRole('button',{name:"Uložené vozáky"}).click();
  await expect(page.getByRole('heading',{name:'Uložené vozáky'})).toBeVisible();
  await page.getByRole('button',{name:'Správa',exact:true}).click();
  await page.getByRole('button',{name:"Import a vytvoření"}).click();
  await expect(page.getByRole('heading',{name:'Import a vytvoření vozáku'})).toBeVisible();
  await page.getByRole('button',{name:'Správa',exact:true}).click();
  await expect(page.getByRole('heading',{name:'Správa vozáků'})).toBeVisible();
});

test('batch import preserves existing records and reports individual outcomes', async ({page}) => {
  await login(page);
  const a={...data,order:randomInt(1000000000,1500000000)};
  const b={...data,order:randomInt(1500000000,2000000000)};
  const ids=[a,b].map(d=>({date:d.date,line:d.trips[0].line,order:d.order}));
  const url=id=>base+'/?'+new URLSearchParams({api:'1',action:'detail',...id});
  const csrf=await page.locator('meta[name=csrf]').getAttribute('content');
  const file=(name,d)=>({...payload(d),name});
  try {
    for(const id of ids)expect((await page.request.get(url(id))).status()).toBe(404);
    await page.getByRole('button',{name:'Import JSON',exact:true}).click();
    await page.locator('#import-file').setInputFiles([file('a.json',a),file('b.json',b),file('invalid.json',{})]);
    await page.locator('#import-confirm').click();
    await expect(page.locator('#import-status')).toContainText('Uloženo 2 z 3 souborů.');
    await expect(page.locator('#import-diagnostics')).toContainText('invalid.json: Nevalidní JSON');
    await expect(page.locator('.admin-toast')).toHaveCount(0);
    const before=await (await page.request.get(url(ids[0]))).json();
    await page.locator('#import-file').setInputFiles([file('same.json',a),file('changed.json',{...a,note:'must not overwrite'})]);
    await page.locator('#import-confirm').click();
    await expect(page.locator('#import-status')).toContainText('Uloženo 0 z 2 souborů.');
    await expect(page.locator('#import-diagnostics')).toContainText('Identický vozák');
    await expect(page.locator('#import-diagnostics')).toContainText('Existuje – nepřepsáno');
    expect((await (await page.request.get(url(ids[0]))).json()).hash).toBe(before.hash);
  } finally {
    for(const id of ids){
      const res=await page.request.get(url(id));
      if(res.status()===200){
        const {hash}=await res.json();
        expect((await page.request.post(base+'/?api=1&action=delete',{headers:{Origin:base,'X-CSRF-Token':csrf},data:{...id,hash}})).status()).toBe(200);
      }
    }
  }
});


test('catalogue delayed loading and failure survive filtering', async ({page}) => {
  await login(page);
  await page.getByRole('button',{name:'Vozáky',exact:true}).click();
  await expect(page.locator('#catalog-status')).not.toHaveText('Načítám…');
  let release;
  const gate=new Promise(resolve=>{release=resolve;});
  const match=url=>url.searchParams.get('api')==='1'&&url.searchParams.get('action')==='catalog';
  await page.route(match,async route=>{
    await gate;
    await route.fulfill({status:500,contentType:'application/json',body:'{}'});
  });
  try {
    await page.locator('#catalog-refresh').click();
    await expect(page.locator('.admin-skeleton-row')).toHaveCount(3);
    await page.getByRole('button',{name:'Filtrovat',exact:true}).click();
    await expect(page.locator('#catalog-status')).toHaveText('Načítám…');
    await expect(page.locator('.admin-skeleton-row')).toHaveCount(3);
    release();
    await expect(page.locator('#catalog-status')).toHaveText('Katalog nelze načíst.');
    await expect(page.locator('.admin-skeleton-row')).toHaveCount(0);
    await page.getByRole('button',{name:'Zrušit filtry'}).click();
    await expect(page.locator('#catalog-status')).toHaveText('Katalog nelze načíst.');
  } finally {
    release();
    await page.unroute(match);
  }
  await page.locator('#catalog-refresh').click();
  await expect(page.locator('#catalog-status')).toHaveText(/Vozáky:|Žádné odpovídající vozáky|Žádné uložené vozáky/);
});


test('error recovery and empty filtered catalogue',async ({page})=>{
  // Unknown paths may be rejected by Apache before PHP; exercise an application route.
  const missing=await page.goto(base+'/2026-02-30');
  expect(missing.status()).toBe(404);
  await expect(page.getByRole('heading',{name:'Stránka nenalezena'})).toBeVisible();
  await page.getByRole('link',{name:'Zpět na katalog',exact:true}).click();
  await expect(page.getByRole('heading',{name:'Přehled vozáků'})).toBeVisible();
  const invalid=await page.goto(base+'/?line=-1');
  expect(invalid.status()).toBe(400);
  await expect(page.getByRole('heading',{name:'Neplatný filtr'})).toBeVisible();
  await page.goto(base+'/?date=1900-01-01&order=2147483647');
  await expect(page.getByRole('link',{name:'Zobrazit všechny dostupné vozáky'})).toBeVisible();
  await login(page);
  const catalogRoute=url=>url.searchParams.get('api')==='1'&&url.searchParams.get('action')==='catalog';
  await page.route(catalogRoute,route=>route.abort('failed'));
  try{
    await page.getByRole('button',{name:'Vozáky',exact:true}).click();
    await expect(page.locator('#catalog-status')).toHaveText('Katalog nelze načíst.');
  }finally{await page.unroute(catalogRoute);}
  await page.locator('#catalog-refresh').click();
  await expect(page.locator('#catalog-status')).toHaveText(/^(Vozáky:|Žádné uložené vozáky\.|Žádné odpovídající vozáky\.)/);
});
)})});
  try {
    await page.getByRole('button',{name:'Import JSON',exact:true}).click();
    await page.locator('#import-file').setInputFiles(payload({}));
    await expect(page.locator('#import-status')).toHaveText('Import nelze provést.');
    await expect(page.getByRole('link',{name:'Specifikace JSON 1.0'}).first()).toBeVisible();
    await page.locator('#import-new').click();
    await expect(page.locator('#import-editor')).toHaveValue(/"version"/);
    await expect(page.locator('.json-editor-paint').first()).toContainText('version');
    await page.locator('#import-editor').fill(' '.repeat(200001));
    await expect(page.locator('.json-editor-wrap').first()).toHaveClass(/json-editor-plain/);
    await page.locator('#import-editor').fill(JSON.stringify(data));
    await expect(page.locator('.json-editor-wrap').first()).not.toHaveClass(/json-editor-plain/);
    await page.locator('#import-check').click();
    await expect(page.locator('#import-confirm')).toBeEnabled();
    await page.locator('#import-confirm').click();
    await expect(page.locator('#import-status')).toHaveText('Vozák uložen.');
    await page.locator('#import-file').setInputFiles([]);
    await page.locator('#import-file').setInputFiles(payload(data));
    await expect(page.locator('#import-status')).toContainText('Vozák již existuje');
    await page.getByRole('button',{name:'Vozáky',exact:true}).click();
    await expect(row).toContainText('Neveřejný');
    const detailUrl = base+'/'+identity.date+'/'+identity.line+'-'+identity.order;
    const guest = await page.context().browser().newContext();
    try {
      expect((await guest.request.get(detailUrl)).status()).toBe(404);
      const adminView = await page.request.get(detailUrl);
      expect(adminView.status()).toBe(200);
      expect(await adminView.text()).toContain('mileage-summary');
      const dayView=await page.request.get(base+'/'+identity.date);
      expect(dayView.status()).toBe(200);
      expect(await dayView.text()).toContain('Kilometry za celý provozní den');
      const catalogue = await page.request.get(base+'/?date='+identity.date+'&order='+identity.order);
      expect(await catalogue.text()).toContain('href="/'+identity.date+'/'+identity.line+'-'+identity.order+'"');
    } finally { await guest.close(); }

    await row.getByRole('button',{name:/Otevřít vozák/}).click();
    await expect(page.locator('#detail-publish')).toHaveText('Zveřejnit vozák');
    // VZ-04: real browser, real fonts, canvas and PNG download.
    const graphicsRoute=url=>url.searchParams.get('api')==='1'&&url.searchParams.get('action')==='graphics';
    await page.route(graphicsRoute,route=>route.fulfill({status:500,contentType:'application/json',body:'{}'}));
    await page.locator('#detail-graphics').click();
    await expect(page.locator('[data-view=graphics]')).toBeVisible();
    await expect(page.locator('[data-view=detail]')).toBeHidden();
    await expect(page.locator('#graphics-retry')).toBeVisible();
    await page.unroute(graphicsRoute);
    let releaseGraphics;
    const graphicsGate=new Promise(resolve=>{releaseGraphics=resolve;});
    await page.route(graphicsRoute,async route=>{await graphicsGate;await route.fulfill({status:500,contentType:'application/json',body:'{}'});});
    try {
      await page.locator('#graphics-retry').click();
      await expect(page.locator('#graphics-loading')).toBeVisible();
      await page.locator('#graphics-back').click();
      await expect(page.locator('[data-view=detail]')).toBeVisible();
      releaseGraphics();
      await expect(page.locator('#graphics-panel')).toBeHidden();
    } finally {releaseGraphics();await page.unroute(graphicsRoute);}
    await page.locator('#detail-graphics').click();
    const canvas=page.locator('#graphics-preview canvas').first();
    await expect(canvas).toBeVisible({timeout:20000});
    await expect(canvas).toHaveAttribute('width','1080');
    await expect(canvas).toHaveAttribute('height','1920');
    await checkResponsive(page);
    await page.locator('#graphics-format').selectOption('post');
    await expect(canvas).toHaveAttribute('height','1350');
    await expect(page.locator('#graphics-photo-panel')).toBeHidden();
    await page.locator('#graphics-scope').selectOption('all');
    await page.locator('#graphics-mode').selectOption('timeline');
    await page.locator('#graphics-stops summary').click();
    const optionalStop=page.locator('#graphics-stop-list select:not(:disabled)').first();
    await expect(optionalStop).toBeVisible();
    const stopIdentity=await optionalStop.evaluate(el=>({line:el.dataset.line,key:el.dataset.stopKey}));
    const selector=await page.evaluate(id=>'#graphics-stop-list select[data-line='+CSS.escape(id.line)+'][data-stop-key='+CSS.escape(id.key)+']',stopIdentity);
    const preference=page.locator(selector);
    await expect(preference).toHaveCount(1);
    await preference.focus();
    await preference.selectOption('show');
    await expect(preference).toBeFocused();
    await expect(preference).toHaveValue('show');
    await page.locator('#graphics-back').click();
    await page.locator('#detail-graphics').click();
    await expect(canvas).toBeVisible();
    await page.locator('#graphics-format').selectOption('post');
    await page.locator('#graphics-scope').selectOption('all');
    await page.locator('#graphics-mode').selectOption('timeline');
    if(!(await page.locator('#graphics-stops').evaluate(el=>el.open)))await page.locator('#graphics-stops summary').click();
    await expect(preference).toHaveValue('show');
    await preference.selectOption('auto');
    await expect(preference).toHaveValue('auto');
    await page.locator('#graphics-stops summary').click();
    await expect(canvas).toBeVisible();
    const sections=page.locator('#graphics-preview > section');
    await expect(sections.first()).toBeVisible();
    const count=await sections.count();
    expect(count).toBeGreaterThan(0);
    await expect(page.locator('#graphics-preview > section:visible')).toHaveCount(1);
    if(count>1){
      await expect(page.locator('#graphics-pagination')).toBeVisible();
      await expect(page.locator('#graphics-prev')).toBeDisabled();
      await page.locator('#graphics-next').click();
      await expect(page.locator('#graphics-page-number')).toHaveText('2 / '+count);
      await expect(sections.nth(1)).toBeVisible();
      await expect(sections.first()).toBeHidden();
      await expect(page.locator('#graphics-download-all')).toBeEnabled();
      const downloads=[];
      const collect=download=>downloads.push(download);
      page.on('download',collect);
      try {
        await page.locator('#graphics-download-all').click();
        await expect.poll(()=>downloads.length,{timeout:20000}).toBe(count);
        expect(new Set(downloads.map(d=>d.suggestedFilename())).size).toBe(count);
        for(const d of downloads){
          const bytes=fs.readFileSync(await d.path());
          expect(bytes.subarray(0,8).toString('hex')).toBe('89504e470d0a1a0a');
        }
      } finally {page.off('download',collect);}
      await page.locator('#graphics-prev').click();
      await expect(sections.first()).toBeVisible();
    }else{
      await expect(page.locator('#graphics-pagination')).toBeHidden();
      await expect(page.locator('#graphics-download-all')).toBeHidden();
    }
    const downloadButton=page.locator('#graphics-preview').getByRole('button',{name:/Stáhnout PNG/}).first();
    await expect(downloadButton).toBeEnabled();
    const [download]=await Promise.all([page.waitForEvent('download'),downloadButton.click()]);
    expect(download.suggestedFilename()).toMatch(/-post(?:-\d+)?\.png$/);
    const png=fs.readFileSync(await download.path());
    expect(png.subarray(0,8).toString('hex')).toBe('89504e470d0a1a0a');
    expect(png.readUInt32BE(16)).toBe(1080);
    expect(png.readUInt32BE(20)).toBe(1350);
    await page.locator('#graphics-format').selectOption('story');
    await expect(page.locator('#graphics-photo-panel')).toBeVisible();
    await page.locator('#graphics-photo').setInputFiles({name:'test.png',mimeType:'image/png',buffer:png});
    await expect(page.locator('#graphics-photo-status')).toHaveText('Fotografie načtena.');
    await page.locator('#graphics-format').selectOption('post');
    await expect(page.locator('#graphics-photo-panel')).toBeHidden();
    await expect(canvas).toHaveAttribute('height','1350');
    await page.locator('#graphics-format').selectOption('story');
    await expect(page.locator('#graphics-photo-status')).toHaveText('Fotografie načtena.');
    await page.locator('#graphics-photo').setInputFiles({name:'invalid.txt',mimeType:'text/plain',buffer:Buffer.from('invalid')});
    await expect(page.locator('#graphics-photo-status')).toHaveText('Použij JPEG, PNG nebo WebP do 20 MB.');
    await page.locator('#graphics-photo').setInputFiles({name:'broken.png',mimeType:'image/png',buffer:Buffer.from('invalid')});
    await expect(page.locator('#graphics-photo-status')).toHaveText('Fotografii nelze načíst nebo je příliš velká.');
    await page.locator('#graphics-photo').setInputFiles({name:'large.png',mimeType:'image/png',buffer:Buffer.alloc(20*1024*1024+1)});
    await expect(page.locator('#graphics-photo-status')).toHaveText('Použij JPEG, PNG nebo WebP do 20 MB.');
    await page.locator('#graphics-photo').setInputFiles({name:'test.png',mimeType:'image/png',buffer:png});
    await expect(page.locator('#graphics-photo-status')).toHaveText('Fotografie načtena.');
    await page.locator('#graphics-photo-clear').click();
    await expect(page.locator('#graphics-photo-status')).toHaveText('');
    await page.locator('#graphics-back').click();
    await expect(page.locator('[data-view=detail]')).toBeVisible();
    await expect(page.locator('[data-view=graphics]')).toBeHidden();
    await expect(page.locator('#graphics-preview canvas')).toHaveCount(0);
    await expect(page.locator('#graphics-stop-list')).toBeEmpty();
    await page.getByRole('button',{name:/Zpět na katalog/}).click();
    await row.getByRole('button',{name:/Otevřít vozák/}).click();
    await expect(page.locator('#detail-publish')).toBeEnabled();
    await page.locator('#detail-publish').click();
    await expect(dialog).toBeVisible();
    await expect(dialog.getByRole('button',{name:'Zrušit'})).toBeFocused();
    await dialog.getByRole('button',{name:'Zrušit'}).click();
    await expect(dialog).toHaveCount(0);
    await expect(page.locator('#detail-publish')).toHaveText('Zveřejnit vozák');
    await page.locator('#detail-publish').click();
    await dialog.getByRole('button',{name:'Potvrdit'}).click();
    await expect(page.locator('#graphics-panel')).toBeHidden();
    await expect(page.locator('#detail-publish')).toHaveText('Skrýt vozák');
    const publicContext = await page.context().browser().newContext();
    try {
      const publicView = await publicContext.request.get(detailUrl);
      expect(publicView.status()).toBe(200);
      const html = await publicView.text();
      expect(html).toContain('timetable-scroll');
      expect(html).toContain('timetable-legend');
      expect(html).not.toContain('mileage-summary');
      expect(html).not.toContain('state-personal');
      expect(html).not.toContain('state-break');
      expect(await (await publicContext.request.get(base+'/'+identity.date)).text()).not.toContain('Kilometry za celý provozní den');
      expect(publicView.headers()['cache-control']).toContain('no-store');
    } finally { await publicContext.close(); }

    await expect(page.locator('#detail-publish')).toBeEnabled();
    await page.locator('#detail-edit').click();
    await expect(page.locator('#detail-editor')).toBeVisible();
    await page.locator('#detail-editor').fill(JSON.stringify({...data,note:'Playwright update'}));
    await expect(page.locator('#detail-update')).toBeDisabled();
    await page.locator('#detail-check').click();
    await expect(page.locator('#detail-update')).toBeEnabled();
    await page.locator('#detail-update').click();
    await dialog.getByRole('button',{name:'Aktualizovat'}).click();
    await expect(page.locator('#detail-status')).toHaveText('Změna uložena.');
    expect(await (await page.request.get(detailUrl)).text()).toContain('Playwright update');
    const [jsonDownload]=await Promise.all([page.waitForEvent('download'),page.locator('#detail-export').click()]);
    expect(JSON.parse(fs.readFileSync(await jsonDownload.path(),'utf8')).note).toBe('Playwright update');
    const anonymous=await page.context().browser().newContext();
    try {expect(await (await anonymous.request.get(detailUrl)).text()).not.toContain('Playwright update');}
    finally {await anonymous.close();}
    await expect(page.locator('#detail-publish')).toHaveText('Skrýt vozák');
    await page.locator('#detail-publish').click();
    await dialog.getByRole('button',{name:'Potvrdit'}).click();
    await expect(page.locator('#detail-publish')).toHaveText('Zveřejnit vozák');
    await expect(page.locator('#detail-publish')).toBeEnabled();
    const csrf = await page.locator('meta[name=csrf]').getAttribute('content');
    const denied = await page.request.post(base+'/?api=1&action=delete',{headers:{Origin:base},data:identity});
    expect(denied.status()).toBe(403);
    const stale = await page.request.post(base+'/?api=1&action=publish',{headers:{Origin:base,'X-CSRF-Token':csrf},data:{...identity,public:true,hash:'0'.repeat(64)}});
    expect(stale.status()).toBe(409);
    await page.locator('#detail-delete').click();
    await dialog.getByRole('button',{name:'Smazat'}).click();
    await expect(page.locator('#detail-status')).toHaveText('Vozák odstraněn.');
    await page.getByRole('button',{name:'Vozáky',exact:true}).click();
    await expect(row).toHaveCount(0);
    expect((await page.request.get(base+'/?'+query)).status()).toBe(404);
  } finally {
    const r = await page.request.get(base+'/?'+query);
    if(r.status()===200){
      const csrf = await page.locator('meta[name=csrf]').getAttribute('content');
      const {hash}=await r.json();
      const cleanup=await page.request.post(base+'/?api=1&action=delete',{headers:{Origin:base,'X-CSRF-Token':csrf},data:{...identity,hash}});
      expect(cleanup.status()).toBe(200);
    }
  }
});

test('login limiter isolates unknown accounts and logout invalidates cookie', async ({page}) => {
  await page.goto(base+'/?login=1');
  const csrf = await page.locator('input[name=csrf]').getAttribute('value');
  const unknownAccount = '__vozaky_test_'+randomUUID();
  const attempt = () => page.request.post(base+'/', {
    headers:{Origin:base}, maxRedirects:0,
    form:{action:'login',csrf,username:unknownAccount,password:'invalid'}
  });
  for(let i=0;i<10;i++) {
    const response=await attempt();
    expect([200,429]).toContain(response.status());
  }
  expect((await attempt()).status()).toBe(429);
  await login(page);
  const old=(await page.context().cookies()).find(c=>c.name==='vozaky_session');
  const token=await page.locator('meta[name=csrf]').getAttribute('content');
  expect((await page.request.post(base+'/',{headers:{Origin:base},form:{action:'logout',csrf:'wrong'},maxRedirects:0})).status()).toBe(403);
  expect((await page.request.post(base+'/',{headers:{Origin:base},form:{action:'logout',csrf:token},maxRedirects:0})).status()).toBe(303);
  const replay=await page.request.get(base+'/?'+query,{headers:{Cookie:'vozaky_session='+old.value}});
  expect(replay.status()).toBe(401);
});

test('local fonts actually load', async ({page}) => {
  await page.goto(base+'/');
  const loaded=await page.evaluate(async()=>{
    const faces=await Promise.all(['400 16px Barlow','600 16px Barlow','700 16px Barlow','400 32px "Bebas Neue"'].map(f=>document.fonts.load(f,'Příliš žluťoučký kůň')));
    return faces.every(group=>group.length>0 && group.every(face=>face.status==='loaded'));
  });
  expect(loaded).toBe(true);
});

test('administration landing page and navigation', async ({page}) => {
  await login(page);
  await expect(page.locator('.site-desktop')).toHaveCount(1);
  await expect(page.locator('.site-mobile')).toHaveCount(1);
  await expect(page.locator('.site-account')).toHaveCount(1);
  await expect(page.locator('#admin-root .site-nav, #admin-root .site-account')).toHaveCount(0);
  for (const nav of ['.site-desktop','.site-mobile']) {
    await expect(page.locator(nav+' a[aria-current="page"]')).toHaveCount(1);
    await expect(page.locator(nav+' a[aria-current="page"]')).toHaveAttribute('href','/admin');
    await expect(page.locator(nav+' a[href="https://tramstats.anlex.cz/"]')).toHaveCount(1);
  }
  await expect(page.getByRole('heading',{name:'Správa vozáků'})).toBeVisible();
  await expect(page.locator('[data-view=catalog]')).toBeHidden();
  await page.getByRole('button',{name:"Uložené vozáky"}).click();
  await expect(page.getByRole('heading',{name:'Uložené vozáky'})).toBeVisible();
  await page.getByRole('button',{name:'Správa',exact:true}).click();
  await page.getByRole('button',{name:"Import a vytvoření"}).click();
  await expect(page.getByRole('heading',{name:'Import a vytvoření vozáku'})).toBeVisible();
  await page.getByRole('button',{name:'Správa',exact:true}).click();
  await expect(page.getByRole('heading',{name:'Správa vozáků'})).toBeVisible();
});

test('batch import preserves existing records and reports individual outcomes', async ({page}) => {
  await login(page);
  const a={...data,order:randomInt(1000000000,1500000000)};
  const b={...data,order:randomInt(1500000000,2000000000)};
  const ids=[a,b].map(d=>({date:d.date,line:d.trips[0].line,order:d.order}));
  const url=id=>base+'/?'+new URLSearchParams({api:'1',action:'detail',...id});
  const csrf=await page.locator('meta[name=csrf]').getAttribute('content');
  const file=(name,d)=>({...payload(d),name});
  try {
    for(const id of ids)expect((await page.request.get(url(id))).status()).toBe(404);
    await page.getByRole('button',{name:'Import JSON',exact:true}).click();
    await page.locator('#import-file').setInputFiles([file('a.json',a),file('b.json',b),file('invalid.json',{})]);
    await page.locator('#import-confirm').click();
    await expect(page.locator('#import-status')).toContainText('Uloženo 2 z 3 souborů.');
    await expect(page.locator('#import-diagnostics')).toContainText('invalid.json: Nevalidní JSON');
    await expect(page.locator('.admin-toast')).toHaveCount(0);
    const before=await (await page.request.get(url(ids[0]))).json();
    await page.locator('#import-file').setInputFiles([file('same.json',a),file('changed.json',{...a,note:'must not overwrite'})]);
    await page.locator('#import-confirm').click();
    await expect(page.locator('#import-status')).toContainText('Uloženo 0 z 2 souborů.');
    await expect(page.locator('#import-diagnostics')).toContainText('Identický vozák');
    await expect(page.locator('#import-diagnostics')).toContainText('Existuje – nepřepsáno');
    expect((await (await page.request.get(url(ids[0]))).json()).hash).toBe(before.hash);
  } finally {
    for(const id of ids){
      const res=await page.request.get(url(id));
      if(res.status()===200){
        const {hash}=await res.json();
        expect((await page.request.post(base+'/?api=1&action=delete',{headers:{Origin:base,'X-CSRF-Token':csrf},data:{...id,hash}})).status()).toBe(200);
      }
    }
  }
});


test('catalogue delayed loading and failure survive filtering', async ({page}) => {
  await login(page);
  await page.getByRole('button',{name:'Vozáky',exact:true}).click();
  await expect(page.locator('#catalog-status')).not.toHaveText('Načítám…');
  let release;
  const gate=new Promise(resolve=>{release=resolve;});
  const match=url=>url.searchParams.get('api')==='1'&&url.searchParams.get('action')==='catalog';
  await page.route(match,async route=>{
    await gate;
    await route.fulfill({status:500,contentType:'application/json',body:'{}'});
  });
  try {
    await page.locator('#catalog-refresh').click();
    await expect(page.locator('.admin-skeleton-row')).toHaveCount(3);
    await page.getByRole('button',{name:'Filtrovat',exact:true}).click();
    await expect(page.locator('#catalog-status')).toHaveText('Načítám…');
    await expect(page.locator('.admin-skeleton-row')).toHaveCount(3);
    release();
    await expect(page.locator('#catalog-status')).toHaveText('Katalog nelze načíst.');
    await expect(page.locator('.admin-skeleton-row')).toHaveCount(0);
    await page.getByRole('button',{name:'Zrušit filtry'}).click();
    await expect(page.locator('#catalog-status')).toHaveText('Katalog nelze načíst.');
  } finally {
    release();
    await page.unroute(match);
  }
  await page.locator('#catalog-refresh').click();
  await expect(page.locator('#catalog-status')).toHaveText(/Vozáky:|Žádné odpovídající vozáky|Žádné uložené vozáky/);
});


test('error recovery and empty filtered catalogue',async ({page})=>{
  const missing=await page.goto(base+'/unknown');
  expect(missing.status()).toBe(404);
  await expect(page.getByRole('heading',{name:'Stránka nenalezena'})).toBeVisible();
  await page.getByRole('link',{name:'Zpět na katalog',exact:true}).click();
  await expect(page.getByRole('heading',{name:'Přehled vozáků'})).toBeVisible();
  const invalid=await page.goto(base+'/?line=-1');
  expect(invalid.status()).toBe(400);
  await expect(page.getByRole('heading',{name:'Neplatný filtr'})).toBeVisible();
  await page.goto(base+'/?date=1900-01-01&order=2147483647');
  await expect(page.getByRole('link',{name:'Zobrazit všechny dostupné vozáky'})).toBeVisible();
  await login(page);
  const catalogRoute=url=>url.searchParams.get('api')==='1'&&url.searchParams.get('action')==='catalog';
  await page.route(catalogRoute,route=>route.abort('failed'));
  try{
    await page.getByRole('button',{name:'Vozáky',exact:true}).click();
    await expect(page.locator('#catalog-status')).toHaveText('Katalog nelze načíst.');
  }finally{await page.unroute(catalogRoute);}
  await page.locator('#catalog-refresh').click();
  await expect(page.locator('#catalog-status')).toHaveText(/^(Vozáky:|Žádné uložené vozáky\.|Žádné odpovídající vozáky\.)/);
});
