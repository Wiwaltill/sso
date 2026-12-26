const {chromium}=require('playwright')
const {mkdtemp,cp,writeFile,readFile,rm}=require('node:fs/promises')
const {tmpdir}=require('node:os')
const {join}=require('node:path')
const {spawn,execFileSync}=require('node:child_process')
const assert=require('node:assert/strict')
const net=require('node:net')

;(async()=>{
 const root=await mkdtemp(join(tmpdir(),'portal-auth-ui-'))
 let server,browser
 try{
   await cp('src',join(root,'src'),{recursive:true})
   await cp('public',join(root,'public'),{recursive:true})
   execFileSync(process.env.PHP||'php',['tests/auth-ui-fixture.php',root,'--services'])
   const reservation=net.createServer();await new Promise(r=>reservation.listen(0,'127.0.0.1',r));const port=reservation.address().port;await new Promise(r=>reservation.close(r))
   const base=`http://127.0.0.1:${port}/`
   await writeFile(join(root,'router.php'),`<?php
$_SERVER['HTTPS']='on';
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if($path==='/handoff'){
 require __DIR__.'/src/settings.php';require __DIR__.'/src/saml.php';
 ProductionPortal\\samlPost('http://127.0.0.1:${port}/receive','<test>synthetic</test>','sample-relay',['company_name'=>'Example & Co','theme'=>'dark','primary_color'=>'#f7941d','header_color'=>'#213c4a'],false,'Production Cloud');
}
if($path==='/handoff-wordpress'){
 require __DIR__.'/src/settings.php';require __DIR__.'/src/saml.php';
 ProductionPortal\\samlPost('http://127.0.0.1:${port}/wp-login.php?saml_acs','<test>synthetic</test>','sample-relay',ProductionPortal\\defaultDesign(),false,'WordPress');
}
if($path==='/handoff-generic'){
 require __DIR__.'/src/settings.php';require __DIR__.'/src/saml.php';
 ProductionPortal\\samlPost('http://127.0.0.1:${port}/acs?handler=saml&tenant=example','<test>synthetic</test>','sample-relay',ProductionPortal\\defaultDesign(),false,'External service');
}
if(($path==='/wp-login.php' && isset($_GET['saml_acs'])) || $path==='/acs'){
 header('Cache-Control: no-store');echo '<p id="received">'.htmlspecialchars(json_encode(['query'=>$_SERVER['QUERY_STRING'],'post'=>$_POST]),ENT_QUOTES,'UTF-8').'</p>';return;
}
if($path==='/receive'){
 header('Cache-Control: no-store');echo '<p id="received">'.htmlspecialchars(json_encode($_POST),ENT_QUOTES,'UTF-8').'</p>';return;
}
if($path!=='/index.php' && is_file(__DIR__.'/public'.$path))return false;
require __DIR__.'/public/index.php';`)
   const logs=[]
   server=spawn(process.env.PHP||'php',['-S',`127.0.0.1:${port}`,'-t',join(root,'public'),join(root,'router.php')])
   server.stdout.on('data',b=>logs.push(b.toString()));server.stderr.on('data',b=>logs.push(b.toString()))
   for(let i=0;i<60;i++){
     try{await fetch(base+'index.php');break}catch{if(i===59)throw Error('PHP test server unavailable: '+logs.join('').slice(-2000));await new Promise(r=>setTimeout(r,100))}
   }
   browser=await chromium.launch({executablePath:process.env.CHROME_BIN||(process.platform==='darwin'?'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome':'google-chrome')})
   const serveAssets=async page=>page.context().route(/\/(?:assets\/.*|[^/]+\.(?:css|js))(?:\?.*)?$/,async route=>{const path=new URL(route.request().url()).pathname;await route.fulfill({path:join(root,'public',path)})})
   const errors=[]
   const automatic=await browser.newPage()
   await serveAssets(automatic)
   automatic.on('pageerror',e=>errors.push(e.message))
   await automatic.goto(base+'handoff')
   await automatic.waitForSelector('#received')
   assert.deepEqual(JSON.parse(await automatic.textContent('#received')),{SAMLResponse:Buffer.from('<test>synthetic</test>').toString('base64'),RelayState:'sample-relay'})
   const manual=await browser.newPage({javaScriptEnabled:false,viewport:{width:320,height:700}})
   await serveAssets(manual)
   const response=await manual.goto(base+'handoff')
   assert((response.headers()['content-security-policy']||'').includes("frame-ancestors 'none'"))
   assert.equal(await manual.getByRole('button',{name:'Zum Dienst',exact:true}).isVisible(),true)
   assert.equal(await manual.getByRole('link',{name:'Abbrechen',exact:true}).getAttribute('href'),'/index.php')
   assert.equal(await manual.locator('.bi-box-arrow-in-right').count(),1)
   assert((await manual.textContent('main')).includes('Anmeldung im Produktionsportal war erfolgreich'))
   assert.equal(await manual.locator('form').count(),1)
   assert.equal(await manual.locator('form').getAttribute('method'),'post')
   assert((await manual.textContent('main')).includes('Production Cloud'))
   // JavaScript is disabled, so use computed layout through the browser protocol.
   assert(await manual.evaluate(()=>document.documentElement.scrollWidth<=innerWidth))
   assert.equal(await manual.locator('button').evaluate(el=>getComputedStyle(el).backgroundColor),'rgb(247, 148, 29)')
   assert.equal(await manual.locator('header').evaluate(el=>getComputedStyle(el).backgroundColor),'rgb(33, 60, 74)')
   if(process.env.PORTAL_TEST_SCREENSHOT)await manual.screenshot({path:process.env.PORTAL_TEST_SCREENSHOT,fullPage:true,animations:'disabled'})
   await manual.getByRole('button',{name:'Zum Dienst',exact:true}).click({force:true})
   assert.deepEqual(JSON.parse(await manual.textContent('#received')),{SAMLResponse:Buffer.from('<test>synthetic</test>').toString('base64'),RelayState:'sample-relay'})
   await automatic.goto(base+'handoff-wordpress')
   await automatic.waitForSelector('#received')
   assert.deepEqual(JSON.parse(await automatic.textContent('#received')),{query:'saml_acs',post:{SAMLResponse:Buffer.from('<test>synthetic</test>').toString('base64'),RelayState:'sample-relay'}})
   await manual.goto(base+'handoff-wordpress')
   assert.equal(await manual.locator('form').getAttribute('action'),base+'wp-login.php?saml_acs')
   await manual.getByRole('button',{name:'Zum Dienst',exact:true}).click({force:true})
   await manual.waitForSelector('#received')
   assert.equal(JSON.parse(await manual.textContent('#received')).query,'saml_acs')
   await automatic.goto(base+'handoff-generic')
   await automatic.waitForSelector('#received')
   assert.equal(JSON.parse(await automatic.textContent('#received')).query,'handler=saml&tenant=example')
   await manual.goto(base+'handoff-generic')
   await manual.getByRole('button',{name:'Zum Dienst',exact:true}).click({force:true})
   await manual.waitForSelector('#received')
   assert.equal(JSON.parse(await manual.textContent('#received')).query,'handler=saml&tenant=example')
   const page=await browser.newPage()
   await serveAssets(page)
   page.on('pageerror',e=>errors.push(e.message))
   await page.goto(base+'index.php')
   if(process.env.PORTAL_TEST_LOGIN_SCREENSHOT){
     await page.setViewportSize({width:393,height:850})
     await page.screenshot({path:process.env.PORTAL_TEST_LOGIN_SCREENSHOT,fullPage:true,animations:'disabled'})
     await page.setViewportSize({width:1280,height:720})
   }
   await page.fill('[name=username]','fixture');await page.fill('[name=password]','wrong-password');await page.check('[name=remember]')
   await page.getByRole('button',{name:'Passwort anzeigen',exact:true}).click()
   assert.equal(await page.locator('[name=password]').getAttribute('type'),'text')
   const invalidLogin=page.waitForResponse(r=>r.request().method()==='POST')
   await page.getByRole('button',{name:'Anmelden',exact:true}).click()
   const invalid=await invalidLogin;assert.equal(invalid.status(),401)
   assert((invalid.headers()['content-type']||'').includes('application/json'))
   await page.getByRole('alert').waitFor()
   await page.waitForFunction(()=>!document.querySelector('form[aria-busy="true"]'))
   assert.equal(await page.locator('[name=username]').inputValue(),'fixture')
   assert.equal(await page.locator('[name=remember]').isChecked(),true)
   assert.equal(await page.locator('[name=password]').getAttribute('type'),'password')
   await page.fill('[name=password]','test-only-password')
   await page.getByRole('button',{name:'Anmelden',exact:true}).click()
   await page.locator('a[href="?page=profile"]').waitFor()
   const cancelPage=await browser.newPage({storageState:await page.context().storageState()})
   await serveAssets(cancelPage)
   await cancelPage.goto(base+'handoff',{waitUntil:'domcontentloaded'})
   await cancelPage.getByRole('link',{name:'Abbrechen',exact:true}).focus()
   await cancelPage.waitForTimeout(1100)
   assert.equal(new URL(cancelPage.url()).pathname,'/handoff','Focusing cancel did not stop pending SAML POST')
   await cancelPage.getByRole('button',{name:'Zum Dienst',exact:true}).click({force:true})
   await cancelPage.waitForSelector('#received')
   await cancelPage.goto(base+'handoff',{waitUntil:'domcontentloaded'})
   await cancelPage.getByRole('link',{name:'Abbrechen',exact:true}).click({force:true})
   await cancelPage.waitForTimeout(1100)
   assert.equal(new URL(cancelPage.url()).pathname,'/index.php','Cancelled SAML handoff still navigated')
   await cancelPage.goto(base+'index.php?launch=link%3A1')
   assert(!(await cancelPage.textContent('main')).includes('war erfolgreich'))
   await cancelPage.getByRole('link',{name:'Abbrechen',exact:true}).click({force:true})
   await cancelPage.waitForTimeout(1100)
   assert.equal(new URL(cancelPage.url()).pathname,'/index.php','Cancelled service launch still navigated')
   assert.equal(await cancelPage.locator('a[href="?page=profile"]').count(),1,'Cancel ended portal session')
   await cancelPage.close()
   const serviceTicket=JSON.parse(await readFile(join(root,'service-ticket.json'),'utf8'))
   const serviceReply=await fetch(base+'index.php?api=v1/services',{method:'POST',headers:{'X-Portal-Key':'b'.repeat(64),'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({client_id:'a'.repeat(64),...serviceTicket})})
   assert.equal(serviceReply.status,200)
   const menu=await serviceReply.json()
   assert.equal(menu.services.length,1) // Calling tool excluded; ungranted link excluded.
   assert.equal(menu.services[0].url,'https://app.example.org/path?view=team&sort=name')
   assert.equal(menu.services[0].launch_url,'https://portal.example.org/index.php?launch=link%3A1')
   assert.equal('order_key' in menu.services[0],false)
   const serviceLinks=page.locator('a.portal-service')
   assert.equal(await serviceLinks.count(),2)
   for(const link of await serviceLinks.all()){
     assert.equal(await link.getAttribute('target'),'_blank')
     assert.match(await link.getAttribute('href'),/^index\.php\?launch=(client|link)%3A/)
   }
   assert.equal(await page.locator('.dropdown-item[href*="launch="]').count(),2)
   const launchManual=await browser.newPage({javaScriptEnabled:false,storageState:await page.context().storageState(),viewport:{width:320,height:700}})
   await serveAssets(launchManual)
   for(const [key,target] of [['link:1','https://app.example.org/path?view=team&sort=name'],['client:aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa','https://tool.example.org/admin']]){
     const response=await launchManual.goto(base+'index.php?launch='+encodeURIComponent(key))
     assert.equal(response.status(),200)
     assert.equal(await launchManual.getByRole('heading',{name:'Dienst wird geöffnet'}).isVisible(),true)
     assert.equal(await launchManual.getByRole('link',{name:'Zum Dienst',exact:true}).getAttribute('href'),target)
     assert(await launchManual.evaluate(()=>document.documentElement.scrollWidth<=innerWidth))
   }
   for(const key of ['link:2','link:999','client:missing','https://other.example.org/']){
     const response=await launchManual.goto(base+'index.php?launch='+encodeURIComponent(key))
     assert.equal(response.status(),403)
     assert.equal(await launchManual.locator('#portal-service-continue').count(),0)
   }
   await page.context().route('https://app.example.org/**',route=>route.fulfill({body:'<p id="destination">Service opened</p>',contentType:'text/html'}))
   const popupPromise=page.waitForEvent('popup')
   await page.locator('a.portal-service[href*="link%3A1"]').click()
   const popup=await popupPromise
   await popup.getByRole('heading',{name:'Dienst wird geöffnet'}).waitFor()
   await popup.waitForURL('https://app.example.org/**')
   assert.equal(popup.url(),'https://app.example.org/path?view=team&sort=name')
   await popup.close()
   const guest=await browser.newPage({javaScriptEnabled:false})
   await serveAssets(guest)
   await guest.goto(base+'index.php?launch=client%3Aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa')
   assert.equal(await guest.locator('#portal-service-continue').count(),0)
   assert.equal(await guest.locator('[name=return_to]').inputValue(),'index.php?launch=client%3Aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa')
   await guest.fill('[name=username]','fixture');await guest.fill('[name=password]','wrong-password')
   const failedNative=guest.waitForResponse(r=>r.request().method()==='POST')
   await guest.getByRole('button',{name:'Anmelden',exact:true}).click({force:true})
   assert.equal((await failedNative).status(),401)
   assert.equal(await guest.locator('[name=username]').inputValue(),'fixture')
   assert.equal(await guest.locator('[name=password]').inputValue(),'','Server reflected a submitted password')
   assert.equal(await guest.locator('[name=return_to]').inputValue(),'index.php?launch=client%3A'+ 'a'.repeat(64))
   assert.equal(await guest.locator('[data-initial-toast][role=alert]').count(),1)
   await guest.fill('[name=password]','test-only-password')
   await guest.getByRole('button',{name:'Anmelden',exact:true}).click({force:true})
   await guest.getByRole('heading',{name:'Dienst wird geöffnet'}).waitFor()
   assert.equal(await guest.getByRole('link',{name:'Zum Dienst',exact:true}).getAttribute('href'),'https://tool.example.org/admin')
   await guest.context().route('https://tool.example.org/**',route=>route.fulfill({body:'<p id="destination">Service opened</p>',contentType:'text/html'}))
   await guest.getByRole('link',{name:'Zum Dienst',exact:true}).click({force:true})
   await guest.waitForURL('https://tool.example.org/admin')
   await guest.close();await launchManual.close()
   await page.goto(base+'index.php?page=logout')
   await page.getByRole('button',{name:'Überall abmelden',exact:true}).waitFor()
   const forged=await page.request.post(base+'index.php',{form:{action:'logout',csrf:'invalid'}})
   assert.equal(forged.status(),403)
   await page.goto(base+'index.php?page=profile')
   await page.locator('a[href="?page=profile"]').waitFor()
   await page.goto(base+'index.php?page=logout')
   await page.getByRole('button',{name:'Überall abmelden',exact:true}).click()
   await page.locator('[data-portal-logout]').waitFor()
   assert.equal((await page.context().cookies()).some(c=>c.name==='production_portal_remember'),false)
   await page.goto(base+'index.php?page=profile')
   assert.equal(await page.locator('input[name=password]').count(),0)
   assert.equal(await page.locator('a[href="?page=profile"]').count(),0)
   await page.getByRole('link',{name:'Erneut anmelden',exact:true}).click()
   await page.locator('input[name=password]').waitFor()
   assert.deepEqual(errors,[])
   console.log('PASS login styling, password toggle, async/native retry, remembered choice and destination, handoff, SAML POST and logout')
 }finally{
   if(browser)await browser.close()
   if(server){server.kill();await new Promise(r=>server.once('exit',r))}
   await rm(root,{recursive:true,force:true})
 }
})().catch(error=>{console.error(error);process.exit(1)})
