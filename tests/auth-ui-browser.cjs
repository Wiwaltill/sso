const {chromium}=require('playwright')
const {mkdtemp,cp,writeFile,rm}=require('node:fs/promises')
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
   execFileSync(process.env.PHP||'php',['tests/auth-ui-fixture.php',root])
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
   const errors=[]
   const automatic=await browser.newPage()
   automatic.on('pageerror',e=>errors.push(e.message))
   await automatic.goto(base+'handoff')
   await automatic.waitForSelector('#received')
   assert.deepEqual(JSON.parse(await automatic.textContent('#received')),{SAMLResponse:Buffer.from('<test>synthetic</test>').toString('base64'),RelayState:'sample-relay'})
   const manual=await browser.newPage({javaScriptEnabled:false,viewport:{width:320,height:700}})
   const response=await manual.goto(base+'handoff')
   assert((response.headers()['content-security-policy']||'').includes("frame-ancestors 'none'"))
   assert.equal(await manual.getByRole('button',{name:'Weiter',exact:true}).isVisible(),true)
   assert.equal(await manual.locator('form').count(),1)
   assert.equal(await manual.locator('form').getAttribute('method'),'post')
   assert((await manual.textContent('main')).includes('Production Cloud'))
   // JavaScript is disabled, so use computed layout through the browser protocol.
   assert(await manual.evaluate(()=>document.documentElement.scrollWidth<=innerWidth))
   assert.equal(await manual.locator('button').evaluate(el=>getComputedStyle(el).backgroundColor),'rgb(247, 148, 29)')
   assert.equal(await manual.locator('header').evaluate(el=>getComputedStyle(el).backgroundColor),'rgb(33, 60, 74)')
   await manual.getByRole('button',{name:'Weiter',exact:true}).click({force:true})
   assert.deepEqual(JSON.parse(await manual.textContent('#received')),{SAMLResponse:Buffer.from('<test>synthetic</test>').toString('base64'),RelayState:'sample-relay'})
   await automatic.goto(base+'handoff-wordpress')
   await automatic.waitForSelector('#received')
   assert.deepEqual(JSON.parse(await automatic.textContent('#received')),{query:'saml_acs',post:{SAMLResponse:Buffer.from('<test>synthetic</test>').toString('base64'),RelayState:'sample-relay'}})
   await manual.goto(base+'handoff-wordpress')
   assert.equal(await manual.locator('form').getAttribute('action'),base+'wp-login.php?saml_acs')
   await manual.getByRole('button',{name:'Weiter',exact:true}).click({force:true})
   await manual.waitForSelector('#received')
   assert.equal(JSON.parse(await manual.textContent('#received')).query,'saml_acs')
   await automatic.goto(base+'handoff-generic')
   await automatic.waitForSelector('#received')
   assert.equal(JSON.parse(await automatic.textContent('#received')).query,'handler=saml&tenant=example')
   await manual.goto(base+'handoff-generic')
   await manual.getByRole('button',{name:'Weiter',exact:true}).click({force:true})
   await manual.waitForSelector('#received')
   assert.equal(JSON.parse(await manual.textContent('#received')).query,'handler=saml&tenant=example')
   const page=await browser.newPage()
   page.on('pageerror',e=>errors.push(e.message))
   await page.goto(base+'index.php')
   await page.fill('[name=username]','fixture');await page.fill('[name=password]','test-only-password');await page.check('[name=remember]')
   await page.getByRole('button',{name:'Anmelden',exact:true}).click()
   await page.locator('a[href="?page=profile"]').waitFor()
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
   console.log('PASS automatic and manual SAML POST, mobile branding, central logout confirmation, CSRF, session and remember-cookie removal, explicit re-login')
 }finally{
   if(browser)await browser.close()
   if(server){server.kill();await new Promise(r=>server.once('exit',r))}
   await rm(root,{recursive:true,force:true})
 }
})().catch(error=>{console.error(error);process.exit(1)})
