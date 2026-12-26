const fs=require('node:fs');
const assert=require('node:assert/strict');
const {chromium}=require('playwright');
(async()=>{
 const [fixture,bootstrap,stylesheet]=process.argv.slice(2);
 assert(fixture&&bootstrap&&stylesheet,'Pass rendered fixture, Bootstrap CSS and tool stylesheet');
 const browser=await chromium.launch({executablePath:process.env.CHROME_BIN||'google-chrome',headless:true});
 try{
  const page=await browser.newPage();
  for(const width of [320,393,768,1440]){
   await page.setViewportSize({width,height:1000});
   await page.setContent('<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1">'+fs.readFileSync(fixture,'utf8'));
   await page.addStyleTag({content:fs.readFileSync(bootstrap,'utf8')});
   await page.addStyleTag({content:fs.readFileSync(stylesheet,'utf8')});
   assert(await page.locator('[name=role]').isVisible());
   assert(await page.locator('[name=active]').isVisible());
   await page.locator('[name=role]').selectOption('admin');
   assert.equal(await page.locator('[name=role]').inputValue(),'admin');
   await page.locator('[name=active]').uncheck();
   assert.equal(await page.locator('[name=active]').isChecked(),false);
   assert.equal(await page.locator('dialog').count(),0);
   assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),`Overflow at ${width}px`);
   await page.locator('[name=role]').focus();await page.keyboard.press('Tab');
   assert(await page.locator('[name=active]').evaluate(el=>el===document.activeElement));
  }
  console.log('PASS inline role/status controls, keyboard and long profiles at 320/393/768/1440px');
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exit(1)});
