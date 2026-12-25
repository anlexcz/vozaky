const {test, expect} = require('@playwright/test');
const fs = require('node:fs');
const base = 'http://vozaky.local';
const fixture = 'C:/Vozaky/repo/app-v1/tests/fixtures/05-bp-deleny.json';
const data = JSON.parse(fs.readFileSync(fixture,'utf8'));
// Keep all relative times intact; use a separate order for this test.
data.order = 987654;
const payload = (d) => ({name:'test.json',mimeType:'application/json',buffer:Buffer.from(JSON.stringify(d))});
const identity = {date:data.date,line:data.trips[0].line,order:data.order};
const query = new URLSearchParams({api:'1',action:'detail',...identity});
async function login(page) {
  const username = process.env.VOZAKY_TEST_USERNAME;
  const password = process.env.VOZAKY_TEST_PASSWORD;
  if (!username || !password) throw new Error('Set VOZAKY_TEST_USERNAME and VOZAKY_TEST_PASSWORD locally.');
  await page.goto(base);
  await page.getByLabel('Uživatelské jméno').fill(username);
  await page.getByLabel('Heslo',{exact:true}).fill(password);
  await page.getByRole('button',{name:'Přihlásit se'}).click();
  await expect(page.locator('#admin-root')).toBeVisible();
}
test('authentication boundary', async ({page}) => {
  await page.goto(base);
  await expect(page.getByRole('heading',{name:'Přihlášení'})).toBeVisible();
  expect((await page.request.get(base+'/?'+query)).status()).toBe(401);
  expect((await page.request.post(base+'/?api=1&action=delete',{data:identity})).status()).toBe(401);
  const denied = await page.request.post(base+'/',{form:{action:'login',username:'invalid',password:'invalid'}});
  expect(denied.status()).toBe(403);
  await login(page);
  const cookie = (await page.context().cookies()).find(c=>c.name==='vozaky_session');
  expect(cookie).toBeTruthy();
  expect(cookie.httpOnly).toBe(true);
  expect(cookie.sameSite).toBe('Strict');
  expect(cookie.domain).toBe('vozaky.local');
  await page.getByRole('button',{name:'Odhlásit se'}).click();
  await expect(page.getByRole('heading',{name:'Přihlášení'})).toBeVisible();
  expect((await page.request.get(base+'/?'+query)).status()).toBe(401);
  const replay = await page.request.get(base+'/?'+query,{headers:{Cookie:'vozaky_session='+cookie.value}});
  expect(replay.status()).toBe(401);
});
test('admin lifecycle', async ({page}) => {
  await login(page);
  const existing = await page.request.get(base+'/?'+query);
  expect(existing.status(), 'Test identity must not already exist').toBe(404);
  page.on('dialog', d=>d.accept());
  const row = page.locator('#catalog-rows tr').filter({has:page.getByRole('cell',{name:String(data.order),exact:true})});
  try {
    await page.getByRole('button',{name:'Import JSON',exact:true}).click();
    await page.locator('#import-file').setInputFiles(payload({}));
    await expect(page.locator('#import-status')).toHaveText('Import nelze provést.');
    await page.locator('#import-file').setInputFiles(payload(data));
    await expect(page.locator('#import-confirm')).toBeEnabled();
    await page.locator('#import-confirm').click();
    await expect(page.locator('#import-status')).toHaveText('Vozák uložen.');
    await page.locator('#import-file').setInputFiles([]);
    await page.locator('#import-file').setInputFiles(payload(data));
    await expect(page.locator('#import-status')).toContainText('Vozák již existuje');
    await page.getByRole('button',{name:'Vozáky',exact:true}).click();
    await expect(row).toContainText('Neveřejný');
    await row.getByRole('button',{name:'Otevřít'}).click();
    await expect(page.locator('#detail-publish')).toHaveText('Zveřejnit vozák');
    await page.locator('#detail-publish').click();
    await expect(page.locator('#detail-publish')).toHaveText('Skrýt vozák');
    await expect(page.locator('#detail-publish')).toBeEnabled();
    await page.locator('#detail-file').setInputFiles(payload({...data,note:'Playwright update'}));
    await expect(page.locator('#detail-update')).toBeEnabled();
    await page.locator('#detail-update').click();
    await expect(page.locator('#detail-status')).toHaveText('Změna uložena.');
    await expect(page.locator('#detail-publish')).toHaveText('Skrýt vozák');
    await page.locator('#detail-publish').click();
    await expect(page.locator('#detail-publish')).toHaveText('Zveřejnit vozák');
    await expect(page.locator('#detail-publish')).toBeEnabled();
    const csrf = await page.locator('meta[name=csrf]').getAttribute('content');
    const denied = await page.request.post(base+'/?api=1&action=delete',{headers:{Origin:base},data:identity});
    expect(denied.status()).toBe(403);
    const stale = await page.request.post(base+'/?api=1&action=publish',{headers:{Origin:base,'X-CSRF-Token':csrf},data:{...identity,public:true,hash:'0'.repeat(64)}});
    expect(stale.status()).toBe(409);
    await page.locator('#detail-delete').click();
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
