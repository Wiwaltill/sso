const {chromium}=require('playwright');
const {mkdtemp,cp,writeFile,rm}=require('node:fs/promises');
const {tmpdir}=require('node:os');
const {join}=require('node:path');
const {spawn,execFileSync}=require('node:child_process');
const {deflateRawSync}=require('node:zlib');
const {randomBytes}=require('node:crypto');
const assert=require('node:assert/strict');
const net=require('node:net');
(async()=>{
 const root=await mkdtemp(join(tmpdir(),'portal-consent-'));let server,browser;const errors=[],logs=[],received=[];
 const fixture=mode=>execFileSync(process.env.PHP||'php',['tests/saml-consent-fixture.php',root,mode],{encoding:'utf8'});
 const state=()=>JSON.parse(fixture('state'));
 try{
  await cp('src',join(root,'src'),{recursive:true});await cp('public',join(root,'public'),{recursive:true});fixture('init');
  const listener=net.createServer();await new Promise(r=>listener.listen(0,'127.0.0.1',r));const port=listener.address().port;await new Promise(r=>listener.close(r));
  const base=`http://127.0.0.1:${port}/index.php`;
  await writeFile(join(root,'router.php'),`<?php
$_SERVER['HTTPS']='on';
// Only the disposable test server can expire an already validated pending request.
if(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)==='/expire-fixture'){
 require __DIR__.'/src/local.php';session_name('production_portal');session_start(['use_strict_mode'=>1,'cookie_secure'=>1,'cookie_httponly'=>1,'cookie_samesite'=>'Lax']);
 $handle=$_GET['handle']??null;
 if(!ProductionPortal\\validToken($handle)||!isset($_SESSION['saml_requests'][$handle])){http_response_code(400);exit;}
 $_SESSION['saml_requests'][$handle]['expires']=time()-1;
 header('Location: /index.php?saml_login='.$handle,true,303);exit;
}
require __DIR__.'/public/index.php';`);
  server=spawn(process.env.PHP||'php',['-S',`127.0.0.1:${port}`,'-t',join(root,'public'),join(root,'router.php')]);
  server.stdout.on('data',b=>logs.push(b.toString()));server.stderr.on('data',b=>logs.push(b.toString()));
  for(let i=0;i<80;i++){try{await fetch(base);break;}catch{if(i===79)throw Error('Server unavailable');await new Promise(r=>setTimeout(r,100));}}
  browser=await chromium.launch({executablePath:process.env.CHROME_BIN||(process.platform==='darwin'?'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome':'google-chrome')});
  async function context(options={}){
   const context=await browser.newContext(options);
   await context.route('**/*',async route=>{
    const url=new URL(route.request().url());
    if(url.origin==='https://tool.example.org'){
     assert.equal(url.href,'https://tool.example.org/acs?handler=saml&tenant=example');
     assert.equal(route.request().method(),'POST');
     const form=new URLSearchParams(route.request().postData());received.push({xml:Buffer.from(form.get('SAMLResponse'),'base64').toString('utf8'),relay:form.get('RelayState')});
     await route.fulfill({contentType:'text/html',body:'<p id="received">Signed response received</p>'});return;
    }
    if(url.origin===new URL(base).origin&&/\.(?:js|css|svg|png|woff2?)$/.test(url.pathname)){
     try{await route.fulfill({path:join(root,'public',url.pathname)});return;}catch{}
    }
    await route.continue();
   });return context;
  }
  const ctx=await context({viewport:{width:393,height:850}});const page=await ctx.newPage();page.on('pageerror',e=>errors.push(e.message));
  async function login(page,user='fixture'){
   await page.goto(base);await page.fill('[name=username]',user);await page.fill('[name=password]','test-only-password');await page.getByRole('button',{name:'Anmelden',exact:true}).click();await page.locator('a[href="?page=profile"]').waitFor({state:'attached'});
  }
  function request(client='a',passive=false){
   const xml=`<samlp:AuthnRequest xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol" xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" ID="_${randomBytes(24).toString('hex')}" Version="2.0" IssueInstant="${new Date().toISOString().replace(/\.\d{3}Z$/,'Z')}" Destination="https://portal.example.org/index.php?saml=sso" ProtocolBinding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST"${passive?' IsPassive="true"':''}><saml:Issuer>urn:example:${client}</saml:Issuer></samlp:AuthnRequest>`;
   return base+'?'+new URLSearchParams({saml:'sso',SAMLRequest:deflateRawSync(xml).toString('base64'),RelayState:'sample-relay'});
  }
  const prompt=page=>page.locator('[data-saml-consent]');
  const start=async(page,client='a')=>{await page.goto(request(client));await prompt(page).waitFor();};
  const submit=async(page,value)=>{await prompt(page).locator(`[name=decision][value=${value}]`).click({force:true});};
  const done=page=>page.locator('#received').waitFor();
  await login(page);await start(page);
  assert.equal(await page.locator('input[name=SAMLResponse]').count(),0);assert.equal(received.length,0);assert.equal(state().codes,0);
  assert((await page.locator('main').innerText()).includes('person@example.org'));assert.equal(await page.locator('main script').count(),0);
  assert((await prompt(page).getAttribute('action')).startsWith('index.php?saml_login='));
  if(process.env.PORTAL_TEST_SCREENSHOT)await page.screenshot({path:process.env.PORTAL_TEST_SCREENSHOT,fullPage:true});
  for(const width of [320,393,768,1440]){await page.setViewportSize({width,height:900});assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Consent page overflows');}
  const consentUrl=page.url();
  await prompt(page).locator('[name=csrf]').evaluate(el=>el.value='invalid');
  const forgedResponse=page.waitForResponse(r=>r.request().method()==='POST');await submit(page,'remember');
  assert.equal((await forgedResponse).status(),403);assert.equal(state().confirmations.length,0);assert.equal(state().codes,0);
  await page.goto(consentUrl);await prompt(page).waitFor();
  await submit(page,'once');await done(page);assert.equal(state().confirmations.length,0);assert(received.at(-1).xml.includes('person@example.org'));assert.equal(received.at(-1).relay,'sample-relay');
  await start(page);const cancelledUrl=page.url();const beforeCancel=received.length;await submit(page,'cancel');assert.equal(received.length,beforeCancel);assert.equal(state().confirmations.length,0);assert.equal((await page.goto(cancelledUrl)).status(),400);
  await start(page);await submit(page,'remember');await done(page);assert.equal(state().confirmations.length,1);
  await page.goto(request());await done(page); // Remembered field set skips confirmation.
  fixture('email');await page.goto(request());await done(page);assert(received.at(-1).xml.includes('changed@example.org'));
  fixture('roles-on');await start(page);assert((await page.locator('main').innerText()).includes('Dienstrollen'));await submit(page,'remember');await done(page);
  fixture('role-value');await page.goto(request());await done(page);assert(received.at(-1).xml.includes('APP_ADMIN'));
  fixture('roles-off');await start(page);assert.equal(await page.getByRole('rowheader',{name:'Dienstrollen',exact:true}).count(),0);
  // The field list changes while the form is open: show the new list before issuance.
  fixture('roles-on');const beforeChanged=received.length;await submit(page,'once');await prompt(page).waitFor();assert.equal(received.length,beforeChanged);assert((await page.locator('[role=alert]').innerText()).includes('Datenfelder'));await submit(page,'once');await done(page);
  await start(page,'b');const beforeOther=received.length;
  const wrongCtx=await context();const wrongPage=await wrongCtx.newPage();await login(wrongPage,'member');
  const denied=await wrongPage.evaluate(async({base,handle})=>{
   const csrf=document.querySelector('[name=csrf]').value;return (await fetch(base,{method:'POST',body:new URLSearchParams({action:'saml_consent',saml_handle:handle,csrf,decision:'remember'})})).status;
  },{base,handle:await prompt(page).locator('[name=saml_handle]').inputValue()});assert.equal(denied,400);
  await wrongPage.goto(request('b',true));assert.equal(await prompt(wrongPage).count(),0);assert.equal(received.length,beforeOther);
  await start(wrongPage);await submit(wrongPage,'cancel');assert.equal(state().confirmations.length,1);await wrongCtx.close();
  // Multiple pending tabs have independent confirmation choices.
  const second=await ctx.newPage();await start(second,'b');await submit(second,'once');await done(second);await second.close();
  await submit(page,'cancel');
  const nojs=await context({javaScriptEnabled:false,storageState:await ctx.storageState(),viewport:{width:320,height:900}});const manual=await nojs.newPage();await start(manual,'b');await submit(manual,'once');
  await manual.getByRole('button',{name:'Zum Dienst',exact:true}).click({force:true});await done(manual);await nojs.close();
  fixture('roles-off');await start(page);fixture('revoke');const beforeRevoke=received.length;const revokeResponse=page.waitForResponse(r=>r.request().method()==='POST');await submit(page,'remember');assert.equal((await revokeResponse).status(),403);assert.equal(received.length,beforeRevoke);assert.equal(await page.locator('input[name=SAMLResponse]').count(),0);
  await page.getByRole('heading',{name:'Zugriff verweigert',exact:true}).waitFor();
  assert.equal(await page.locator('[data-portal-transfer]').count(),0);
  assert((await page.locator('[role=alert]').innerText()).includes('nicht freigegeben'));
  await page.getByRole('link',{name:'Zur Übersicht',exact:true}).click();
  await page.locator('a[href="?page=profile"]').waitFor({state:'attached'});
  await start(page,'b');const expiring=await prompt(page).locator('[name=saml_handle]').inputValue();
  const expired=await page.goto(new URL('/expire-fixture?handle='+expiring,base).href);
  assert.equal(expired.status(),400);
  assert.equal(await page.getByRole('heading',{name:'Anmeldung abgelaufen',exact:true}).isVisible(),true);
  assert.equal(await page.locator('input[name=SAMLResponse]').count(),0);
  assert.equal(await page.locator('script[src*="service-transfer"]').count(),0);
  assert((expired.headers()['cache-control']||'').includes('no-store'));
  assert((expired.headers()['content-security-policy']||'').includes("form-action 'none'"));
  assert((expired.headers()['x-robots-tag']||'').includes('noindex'));
  assert.equal(await page.locator('header').count(),1,'Failure page duplicated the header');
  assert.equal(await page.locator('[data-suite-footer]').count(),1,'Failure page lost the shared footer');
  assert((await page.locator('[data-suite-footer]').innerText()).includes('TiLL Esser'));
  for(const width of [320,393,768,1440]){await page.setViewportSize({width,height:900});assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Failure page overflows');}
  if(process.env.PORTAL_TEST_ERROR_SCREENSHOT)await page.screenshot({path:process.env.PORTAL_TEST_ERROR_SCREENSHOT,fullPage:true,animations:'disabled'});
  await page.getByRole('link',{name:'Zur Übersicht',exact:true}).click();
  const blockedContext=await context({javaScriptEnabled:false,storageState:await ctx.storageState(),viewport:{width:320,height:900}});const blocked=await blockedContext.newPage();
  assert.equal((await blocked.goto(request())).status(),403);
  await blocked.getByRole('heading',{name:'Zugriff verweigert',exact:true}).waitFor();
  assert.equal(await blocked.locator('form').count(),0);
  await blocked.getByRole('link',{name:'Zur Übersicht',exact:true}).click({force:true});
  await blocked.locator('a[href="?page=profile"]').waitFor({state:'attached'});await blockedContext.close();
  assert.deepEqual(errors,[]);assert(!logs.join('').includes('Fatal error'));
  console.log('PASS SAML consent: first login, once/remember/cancel, value and field changes, stale forms, real response, CSRF, user/service isolation, parallel tabs, passive requests, grant revocation, branded denied/expired pages, no-JS and mobile layout');
 }catch(e){console.error(logs.join('').slice(-1800));throw e;}
 finally{await browser?.close();server?.kill();await rm(root,{recursive:true,force:true});}
})().catch(e=>{console.error(e);process.exit(1);});
