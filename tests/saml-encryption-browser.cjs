const {chromium}=require('playwright');
const {mkdtemp,cp,writeFile,readFile,rm}=require('node:fs/promises');
const {tmpdir}=require('node:os');
const {join}=require('node:path');
const {spawn,execFileSync}=require('node:child_process');
const assert=require('node:assert/strict');
const net=require('node:net');
(async()=>{
 const root=await mkdtemp(join(tmpdir(),'portal-encryption-'));let server,browser;const errors=[],logs=[];
 try{
  await cp('src',join(root,'src'),{recursive:true});await cp('public',join(root,'public'),{recursive:true});
  execFileSync(process.env.PHP||'php',['tests/saml-encryption-fixture.php',root]);
  const {certificates}=JSON.parse(await readFile(join(root,'encryption-fixture.json'),'utf8'));
  const listener=net.createServer();await new Promise(r=>listener.listen(0,'127.0.0.1',r));const port=listener.address().port;await new Promise(r=>listener.close(r));
  const base=`http://127.0.0.1:${port}/index.php`;
  await writeFile(join(root,'router.php'),`<?php $_SERVER['HTTPS']='on';require __DIR__.'/public/index.php';`);
  server=spawn(process.env.PHP||'php',['-S',`127.0.0.1:${port}`,'-t',join(root,'public'),join(root,'router.php')]);
  server.stdout.on('data',b=>logs.push(b.toString()));server.stderr.on('data',b=>logs.push(b.toString()));
  for(let i=0;i<80;i++){try{await fetch(base);break;}catch{if(i===79)throw Error('Server unavailable');await new Promise(r=>setTimeout(r,100));}}
  browser=await chromium.launch({executablePath:process.env.CHROME_BIN||'google-chrome'});
  const page=await browser.newPage({viewport:{width:393,height:850}});page.on('pageerror',e=>errors.push(e.message));
  const serveAssets=async route=>{
    const url=new URL(route.request().url());
    if(url.origin===new URL(base).origin&&!url.pathname.includes('..')&&/\.(?:js|css|svg|png|woff2?)$/.test(url.pathname)){
      try{await route.fulfill({path:join(root,'public',url.pathname)});return;}catch{}
    }
    await route.continue();
  };
  await page.route('**/*',serveAssets);
  await page.goto(base);await page.fill('[name=username]','fixture');await page.fill('[name=password]','test-only-password');await page.getByRole('button',{name:'Anmelden',exact:true}).click();
  await page.locator('a[href="?page=profile"]').waitFor({state:'attached'});
  const form=()=>page.locator('form').filter({has:page.locator('input[name=client_id]:not([value=""])')}).filter({has:page.locator('[name=saml_sp_certificate]')});
  const open=async()=>{await form().locator('xpath=..').evaluate(el=>el.open=true);await form().locator('[data-saml-encryption]').evaluate(el=>el.open=true);};
  const submit=async(status)=>{
    const response=page.waitForResponse(r=>r.request().method()==='POST'&&r.url().includes('index.php'));
    await form().getByRole('button',{name:'Speichern',exact:true}).click();const res=await response;const data=await res.json();assert.equal(res.status(),status,JSON.stringify(data));
    await page.waitForFunction(()=>!document.querySelector('form[aria-busy="true"]'));
  };
  await page.goto(base+'?page=system');await open();
  assert.equal(await form().locator('[name=saml_encrypt]').isChecked(),false);assert.equal(await form().locator('[name=saml_sp_certificate]').inputValue(),'');
  await form().locator('[name=saml_encrypt]').check();await submit(422);
  assert(await form().locator('[name=saml_encrypt]').isChecked(),'Validation failure erased draft');
  await form().locator('[name=saml_encrypt]').uncheck();
  const xml='<EntityDescriptor xmlns="urn:oasis:names:tc:SAML:2.0:metadata" entityID="urn:example:encryption"><SPSSODescriptor protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol">'+certificates.map(cert=>'<KeyDescriptor use="encryption"><ds:KeyInfo xmlns:ds="http://www.w3.org/2000/09/xmldsig#"><ds:X509Data><ds:X509Certificate>'+cert.replace(/-----[^-]+-----|\s+/g,'')+'</ds:X509Certificate></ds:X509Data></ds:KeyInfo></KeyDescriptor>').join('')+'<AssertionConsumerService Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST" Location="https://service.example.org/wp-login.php?saml_acs" index="0"/></SPSSODescriptor></EntityDescriptor>';
  const preview=async()=>{
    await form().locator('[name=metadata_xml]').locator('xpath=ancestor::details[1]').evaluate(el=>el.open=true);await form().locator('[name=metadata_xml]').fill(xml);
    await form().getByRole('button',{name:'Metadaten laden und prüfen',exact:true}).click();await form().locator('[data-encryption-choice] select').waitFor();
  };
  await preview();assert.equal(await form().locator('[name=saml_sp_certificate]').inputValue(),certificates[0]);assert.equal(await form().locator('[name=saml_encrypt]').isChecked(),false,'Preview enabled encryption automatically');
  await page.reload();await open();assert.equal(await form().locator('[name=saml_sp_certificate]').inputValue(),'','Preview saved certificate without approval');
  await preview();await form().locator('[data-encryption-choice] select').selectOption('1');assert.equal(await form().locator('[name=saml_sp_certificate]').inputValue(),certificates[1]);
  await page.fill('[name=tool_url]','https://draft.example.org/');await form().locator('[name=saml_encrypt]').check();await submit(200);await open();
  assert.equal(await page.inputValue('[name=tool_url]'),'https://draft.example.org/','Encryption save erased unrelated draft');
  await page.reload();await open();assert(await form().locator('[name=saml_encrypt]').isChecked());assert.equal(await form().locator('[name=saml_sp_certificate]').inputValue(),certificates[1]);
  await form().locator('[name=metadata_xml]').locator('xpath=ancestor::details[1]').evaluate(el=>el.open=true);
  await form().locator('[name=metadata_xml]').fill(xml.replaceAll('use="encryption"','use="signing"'));
  await form().getByRole('button',{name:'Metadaten laden und prüfen',exact:true}).click();
  await form().locator('[data-adopt-signing-certificate]').waitFor();
  assert.equal(await form().locator('[name=saml_sp_certificate]').inputValue(),certificates[1],'Signing-only metadata erased or silently replaced saved encryption certificate');
  await form().locator('[data-encryption-choice] select').selectOption('0');
  assert.equal(await form().locator('[name=saml_sp_certificate]').inputValue(),certificates[1],'Signing-only certificate was silently adopted');
  await form().getByRole('button',{name:'Zertifikat auch für Verschlüsselung übernehmen',exact:true}).click();
  assert.equal(await form().locator('[name=saml_sp_certificate]').inputValue(),certificates[0],'Explicit signing-certificate adoption failed');
  await page.reload();await open();assert.equal(await form().locator('[name=saml_sp_certificate]').inputValue(),certificates[1],'Preview silently persisted certificate');
  const test=async(status)=>{
    const response=page.waitForResponse(r=>r.request().method()==='POST'&&r.url().includes('index.php'));
    await form().getByRole('button',{name:'Verschlüsselung testen',exact:true}).click();const res=await response;const result=await res.json();assert.equal(res.status(),status,JSON.stringify(result));
    await page.waitForFunction(()=>!document.querySelector('form[aria-busy="true"]'));return result;
  };
  await form().locator('[name=saml_sp_certificate]').fill('unsaved draft');await page.fill('[name=tool_url]','https://draft.example.org/');
  const diagnostic=await test(200);assert.equal(diagnostic.encryption_test.checks.length,4);assert(!JSON.stringify(diagnostic).includes('SAMLResponse'));
  await form().locator('[data-saml-encryption-result]').getByText('Portalprüfung erfolgreich',{exact:true}).waitFor();
  assert.equal(await form().locator('[name=saml_sp_certificate]').inputValue(),'unsaved draft','Diagnostic erased unsaved certificate');assert.equal(await page.inputValue('[name=tool_url]'),'https://draft.example.org/');
  assert((await form().locator('[data-saml-encryption-result]').innerText()).includes('echte WordPress-Anmeldung'),'Diagnostic did not explain its scope');
  for(const width of [320,393,768,1440]){await page.setViewportSize({width,height:850});assert(await page.evaluate(()=>document.documentElement.scrollWidth<=document.documentElement.clientWidth),'Diagnostic result overflows viewport');}
  await form().locator('[name=saml_sp_certificate]').fill(certificates[1]);assert.equal(await form().locator('[data-saml-encryption-result]').innerText(),'','Old diagnostic result survived changed inputs');
  const client=await form().locator('[name=client_id]').inputValue();
  const csrfDenied=await page.evaluate(async ({base,client})=>(await fetch(base+'?page=system',{method:'POST',headers:{'X-Portal-Async':'1'},body:new URLSearchParams({action:'saml_encryption_test',client_id:client,csrf:'invalid'})})).status,{base,client});assert.equal(csrfDenied,403);
  const memberContext=await browser.newContext();await memberContext.route('**/*',serveAssets);const member=await memberContext.newPage();
  await member.goto(base);await member.fill('[name=username]','member');await member.fill('[name=password]','test-only-password');await member.getByRole('button',{name:'Anmelden',exact:true}).click();await member.locator('a[href="?page=profile"]').waitFor({state:'attached'});
  const denied=await member.evaluate(async ({base,client})=>(await fetch(base+'?page=profile',{method:'POST',headers:{'X-Portal-Async':'1'},body:new URLSearchParams({action:'saml_encryption_test',client_id:client,csrf:document.querySelector('[name=csrf]').value})})).status,{base,client});assert.equal(denied,403);await memberContext.close();
  for(const width of [320,393,768,1440]){await page.setViewportSize({width,height:850});assert(await page.evaluate(()=>document.documentElement.scrollWidth<=document.documentElement.clientWidth),'Encryption form overflows viewport');}
  await form().locator('[name=saml_sp_certificate]').fill('invalid certificate');await submit(422);assert.equal(await form().locator('[name=saml_sp_certificate]').inputValue(),'invalid certificate');
  await page.reload();await open();assert.equal(await form().locator('[name=saml_sp_certificate]').inputValue(),certificates[1],'Invalid edit changed saved certificate');
  await form().locator('[name=saml_encrypt]').uncheck();await submit(200);await page.reload();await open();assert.equal(await form().locator('[name=saml_encrypt]').isChecked(),false);assert.equal(await form().locator('[name=saml_sp_certificate]').inputValue(),certificates[1]);
  await test(422);assert((await form().locator('[data-saml-encryption-result]').innerText()).includes('deaktiviert'));
  assert.deepEqual(errors,[]);assert(!(await page.content()).includes('PRIVATE KEY'));
  console.log('PASS encryption opt-in, metadata certificate selection, explicit persistence, validation, draft preservation, disable-with-certificate preservation and mobile form');
 }catch(e){console.error(errors,logs.join('').slice(-1600));throw e;}
 finally{await browser?.close();server?.kill();await rm(root,{recursive:true,force:true});}
})().catch(e=>{console.error(e);process.exit(1);});
