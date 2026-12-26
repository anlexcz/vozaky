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
