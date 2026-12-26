const {chromium} = require('playwright');
const {mkdtemp,cp,writeFile,readFile,rm} = require('node:fs/promises');
const {tmpdir} = require('node:os');
const {join} = require('node:path');
const {spawn,execFileSync} = require('node:child_process');
const assert = require('node:assert/strict');
const net = require('node:net');

(async () => {
 const root = await mkdtemp(join(tmpdir(),'portal-pairing-')); let server,browser;
 try {
  await cp('src',join(root,'src'),{recursive:true}); await cp('public',join(root,'public'),{recursive:true});
  await cp('tests/pairing-wizard-fixture.php',join(root,'tool.php'));
  execFileSync(process.env.PHP||'php',['tests/auth-ui-fixture.php',root]);
  const listener=net.createServer();await new Promise(r=>listener.listen(0,'127.0.0.1',r));const port=listener.address().port;await new Promise(r=>listener.close(r));
  const base=`http://127.0.0.1:${port}/`;
  await writeFile(join(root,'router.php'),`<?php
$_SERVER['HTTPS']='on';$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if($path==='/tool/settings'){define('PAIRING_TEST_ROOT',__DIR__);require __DIR__.'/tool.php';return;}
if($path!=='/index.php'&&is_file(__DIR__.'/public'.$path))return false;
require __DIR__.'/public/index.php';`);
  const logs=[];server=spawn(process.env.PHP||'php',['-S',`127.0.0.1:${port}`,'-t',join(root,'public'),join(root,'router.php')]);
  server.stdout.on('data',b=>logs.push(b.toString()));server.stderr.on('data',b=>logs.push(b.toString()));
  for(let i=0;i<80;i++){try{await fetch(base+'index.php');break;}catch{if(i===79)throw Error(logs.join('').slice(-2000));await new Promise(r=>setTimeout(r,100));}}
  browser=await chromium.launch({executablePath:process.env.CHROME_BIN||'google-chrome'});
  const context=await browser.newContext({viewport:{width:393,height:850}});const errors=[];context.on('page',p=>p.on('pageerror',e=>errors.push(e.message)));
  await context.route('https://portal.example.org/**',route=>route.fulfill({status:302,headers:{location:base+'index.php'+new URL(route.request().url()).search}}));
  await context.route('https://tool.example.org/sub/settings**',route=>route.fulfill({status:302,headers:{location:base+'tool/settings'+new URL(route.request().url()).search}}));
  const signedOut=await context.newPage();await signedOut.goto(base+'index.php');
  await signedOut.fill('[name=username]','fixture');await signedOut.fill('[name=password]','test-only-password');await signedOut.getByRole('button',{name:'Anmelden',exact:true}).click();
  await signedOut.locator('a[href="?page=profile"]').waitFor({state:'attached'});await signedOut.goto(base+'index.php?page=logout');
  await signedOut.getByRole('button',{name:'Überall abmelden',exact:true}).click();await signedOut.locator('[data-portal-logout]').waitFor();await signedOut.close();
  const tool=await context.newPage();await tool.goto(base+'tool/settings');
  await tool.fill('[name=unrelated]','unsubmitted draft');await tool.setInputFiles('[name=file]',{name:'draft.txt',mimeType:'text/plain',buffer:Buffer.from('draft')});
  await tool.fill('[name=pair_portal]','https://portal.example.org/');await tool.getByRole('button',{name:'Einrichtung starten',exact:true}).click();
  const portalLink=tool.getByRole('link',{name:/Im Portal bestätigen/});await portalLink.waitFor().catch(async e=>{console.error('Wizard diagnostic:',await tool.locator('body').innerText(),errors,logs.join('').slice(-1800));throw e;});
  assert.equal(await tool.inputValue('[name=unrelated]'),'unsubmitted draft');assert.equal(await tool.locator('[name=file]').evaluate(el=>el.files.length),1);
  const href=await portalLink.getAttribute('href');assert(!href.includes('verifier='));
  const popupPromise=context.waitForEvent('page');await portalLink.click();const portal=await popupPromise;await portal.waitForLoadState();
  await portal.fill('[name=username]','fixture');await portal.fill('[name=password]','test-only-password');await portal.getByRole('button',{name:'Anmelden',exact:true}).click();
  await portal.getByRole('heading',{name:'Dienst verbinden',exact:true}).waitFor();
  const csrf=await portal.inputValue('[name=csrf]');const handle=await portal.inputValue('[name=handle]');
  const denied=await portal.evaluate(async ({url,handle})=>(await fetch(url,{method:'POST',body:new URLSearchParams({action:'pair_approve',handle,csrf:'invalid'})})).status,{url:base+'index.php?page=pairing',handle});assert.equal(denied,403);
  await portal.check('[name="initial_users[]"][value="1"]');await portal.getByRole('button',{name:'Verbindung bestätigen',exact:true}).click();
  await portal.getByRole('button',{name:'Geprüfte Verbindung übernehmen',exact:true}).waitFor();
  assert(!portal.url().includes('portal_pair_code='));
  await portal.getByRole('button',{name:'Geprüfte Verbindung übernehmen',exact:true}).click();await portal.getByRole('status').waitFor();
  const stored=JSON.parse(await readFile(join(root,'fixture-tool.json'),'utf8'));assert.match(stored.client_id,/^[a-f0-9]{64}$/);assert.match(stored.key,/^[a-f0-9]{64}$/);
  assert(!(await portal.content()).includes(stored.key),'Key entered browser HTML');
  const api=await portal.request.post(base+'index.php?api=v1/accounts',{form:{client_id:stored.client_id},headers:{'X-Portal-Key':stored.key}});assert.equal(api.status(),200);assert.equal((await api.json()).accounts[0].sub,'1');
  await tool.bringToFront();await tool.evaluate(()=>window.dispatchEvent(new Event('focus')));
  await tool.waitForFunction(()=>document.querySelector('[name=client_id]').value.length===64);
  assert.equal(await tool.inputValue('[name=unrelated]'),'unsubmitted draft');assert.equal(await tool.locator('[name=file]').evaluate(el=>el.files.length),1);
  assert.equal(await tool.locator('[name=portal_key]').getAttribute('required'),null);
  // Metadata preview changes only this service form, and never saves it implicitly.
  await portal.goto(base+'index.php?page=system');
  await portal.bringToFront();
  await context.grantPermissions(['clipboard-read','clipboard-write'],{origin:new URL(base).origin});
  const metadataValues=async()=>{
    const xml=await portal.evaluate(async url=>{const response=await fetch(url,{cache:'no-store'});if(!response.ok)throw Error('Metadata unavailable');return response.text();},base+'index.php?saml=metadata');
    return portal.evaluate(xml=>{
      const doc=new DOMParser().parseFromString(xml,'application/xml');
      return {entity:doc.documentElement.getAttribute('entityID'),sso:doc.getElementsByTagNameNS('urn:oasis:names:tc:SAML:2.0:metadata','SingleSignOnService')[0].getAttribute('Location'),certificate:doc.getElementsByTagNameNS('http://www.w3.org/2000/09/xmldsig#','X509Certificate')[0].textContent};
    },xml);
  };
  const pemBody=pem=>pem.replace(/-----BEGIN CERTIFICATE-----|-----END CERTIFICATE-----|\s/g,'');
  const metadata=await metadataValues();
  assert.equal(await portal.inputValue('#saml-idp-entity'),metadata.entity);
  assert.equal(await portal.inputValue('#saml-idp-sso'),metadata.sso);
  const certificate=await portal.inputValue('#saml-idp-certificate');assert.equal(pemBody(certificate),metadata.certificate);
  assert(!(await portal.content()).includes('PRIVATE KEY'),'Private signing key entered HTML');
  assert.equal(await portal.locator('#saml-idp-dialog').evaluate(el=>el.open),false,'IdP details are expanded by default');
  await portal.getByRole('button',{name:'IdP-Verbindungsdaten anzeigen',exact:true}).click();
  for(const field of ['saml-idp-entity','saml-idp-sso','saml-idp-certificate']){
    assert(await portal.locator('#'+field).evaluate(el=>el.readOnly));
    await portal.locator(`[data-copy-target="${field}"]`).click();
    assert.equal(await portal.evaluate(()=>navigator.clipboard.readText()),await portal.inputValue('#'+field));
  }
  await portal.locator('#saml-idp-dialog [data-close-dialog]').click();await portal.waitForFunction(()=>!document.querySelector('#saml-idp-dialog').open);
  await portal.locator('[name=tool_url]').fill('https://draft.example.org/');
  await portal.getByRole('button',{name:'IdP-Verbindungsdaten anzeigen',exact:true}).click();
  await portal.getByRole('button',{name:'SAML-Zertifikat ersetzen',exact:true}).click();
  await portal.getByRole('alertdialog').getByRole('button',{name:'Abbrechen',exact:true}).click();
  assert.equal(await portal.inputValue('#saml-idp-certificate'),certificate);
  await portal.getByRole('button',{name:'SAML-Zertifikat ersetzen',exact:true}).click();
  await portal.getByRole('alertdialog').getByRole('button',{name:'Zertifikat ersetzen',exact:true}).click();
  await portal.waitForFunction(old=>document.getElementById('saml-idp-certificate').value!==old,certificate,{timeout:60000});
  assert.equal(await portal.inputValue('[name=tool_url]'),'https://draft.example.org/');
  assert.equal(pemBody(await portal.inputValue('#saml-idp-certificate')),(await metadataValues()).certificate);
  await portal.locator('[data-copy-target="saml-idp-certificate"]').click();
  assert.equal(await portal.evaluate(()=>navigator.clipboard.readText()),await portal.inputValue('#saml-idp-certificate'));
  await portal.evaluate(()=>Object.defineProperty(navigator,'clipboard',{configurable:true,value:{writeText:async()=>{throw new DOMException('Denied','NotAllowedError');}}}));
  await portal.locator('[data-copy-target="saml-idp-entity"]').click();
  await portal.getByText('Automatisches Kopieren ist nicht verfügbar. Der Wert ist markiert; kopiere ihn mit Strg+C oder ⌘C.',{exact:true}).waitFor();
  assert(await portal.locator('#saml-idp-entity').evaluate(el=>document.activeElement===el&&el.selectionEnd-el.selectionStart===el.value.length));
  await portal.setViewportSize({width:320,height:760});assert(await portal.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Mobile IdP fields overflow');
  await portal.setViewportSize({width:393,height:850});
  await portal.locator('#saml-idp-dialog [data-close-dialog]').click();await portal.waitForFunction(()=>!document.querySelector('#saml-idp-dialog').open);
  const create=portal.locator('#connected-services details').filter({has:portal.getByText('SSO-Dienst hinzufügen',{exact:true})}).last();
  await create.locator('summary').first().click();
  const form=create.locator('form');await form.locator('[name=name]').fill('External fixture');await form.locator('[name=url]').fill('https://external.example.org/');
  await form.locator('details').filter({has:portal.getByText('SAML für externe Anwendungen · Metadaten importieren',{exact:true})}).locator('summary').click();
  const xml='<EntityDescriptor xmlns="urn:oasis:names:tc:SAML:2.0:metadata" entityID="urn:example:external"><SPSSODescriptor protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol"><AssertionConsumerService Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST" Location="https://external.example.org/wp-login.php?saml_acs" index="0"/><AssertionConsumerService Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST" Location="https://external.example.org/acs?handler=saml&amp;tenant=example" index="1"/></SPSSODescriptor></EntityDescriptor>';
  await form.locator('[name=metadata_xml]').fill(xml);await form.getByRole('button',{name:'Metadaten laden und prüfen',exact:true}).click();
  await form.locator('[data-metadata-preview] select').waitFor();assert.equal(await form.locator('[name=saml_entity_id]').inputValue(),'urn:example:external');assert(await form.locator('[name=external_saml]').isChecked());assert.equal(await form.locator('[name=callback]').inputValue(),'https://external.example.org/wp-login.php?saml_acs');
  await form.locator('[data-metadata-preview] select').selectOption('1');assert.equal(await form.locator('[name=callback]').inputValue(),'https://external.example.org/acs?handler=saml&tenant=example');
  await form.locator('[data-metadata-preview] select').selectOption('0');
  assert.equal(await form.locator('[name=name]').inputValue(),'External fixture');
  await form.getByRole('button',{name:'Dienst anlegen',exact:true}).click();await portal.getByText('Externer SAML-Dienst',{exact:true}).waitFor();
  assert.equal(await portal.getByRole('heading',{name:'Kopplungsdaten',exact:true}).count(),0);
  assert(await portal.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Mobile setup overflow');assert.deepEqual(errors,[]);
  console.log('PASS guided setup, CSRF, backend-only keys, IdP values matching metadata, clipboard and manual fallback, confirmed certificate refresh, draft preservation, mobile layout and external metadata preview/save');
 } finally {if(browser)await browser.close();if(server){server.kill();await new Promise(r=>server.once('exit',r));}await rm(root,{recursive:true,force:true});}
})().catch(e=>{console.error(e);process.exit(1);});
