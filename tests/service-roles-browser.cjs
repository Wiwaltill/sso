const {chromium,webkit}=require('playwright');
const https=require('node:https');
const http=require('node:http');
const {mkdtemp,cp,writeFile,readFile,rm}=require('node:fs/promises');
const {tmpdir}=require('node:os');
const {join}=require('node:path');
const {spawn,execFileSync}=require('node:child_process');
const assert=require('node:assert/strict');
const net=require('node:net');
(async()=>{
 const root=await mkdtemp(join(tmpdir(),'portal-roles-'));let server,browser,tlsServer;
 const logs=[];const errors=[];
 try{
  await cp('src',join(root,'src'),{recursive:true});await cp('public',join(root,'public'),{recursive:true});
  execFileSync(process.env.PHP||'php',['tests/service-roles-fixture.php',root]);
  const listener=net.createServer();await new Promise(r=>listener.listen(0,'127.0.0.1',r));const port=listener.address().port;await new Promise(r=>listener.close(r));
  let base=`http://127.0.0.1:${port}/index.php`;
  await writeFile(join(root,'router.php'),`<?php $_SERVER['HTTPS']='on';$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);if($path!=='/index.php'&&is_file(__DIR__.'/public'.$path))return false;require __DIR__.'/public/index.php';`);
  server=spawn(process.env.PHP||'php',['-S',`127.0.0.1:${port}`,'-t',join(root,'public'),join(root,'router.php')]);
  server.stdout.on('data',b=>logs.push(b.toString()));server.stderr.on('data',b=>logs.push(b.toString()));
  for(let i=0;i<80;i++){try{await fetch(base);break;}catch{if(i===79)throw Error('Server unavailable');await new Promise(r=>setTimeout(r,100));}}
  const useWebKit=process.env.PORTAL_TEST_BROWSER==='webkit';
  if(useWebKit){
    // Safari requires HTTPS for Secure session cookies even on loopback.
    execFileSync('openssl',['req','-x509','-newkey','rsa:2048','-nodes','-days','1','-subj','/CN=localhost','-keyout',join(root,'tls.key'),'-out',join(root,'tls.crt')],{stdio:'ignore'});
    tlsServer=https.createServer({key:await readFile(join(root,'tls.key')),cert:await readFile(join(root,'tls.crt'))},(request,response)=>{
      const upstream=http.request({hostname:'127.0.0.1',port,path:request.url,method:request.method,headers:request.headers},reply=>{response.writeHead(reply.statusCode,reply.headers);reply.pipe(response);});
      upstream.on('error',()=>{response.writeHead(502);response.end();});request.pipe(upstream);
    });
    await new Promise(resolve=>tlsServer.listen(0,'127.0.0.1',resolve));base=`https://127.0.0.1:${tlsServer.address().port}/index.php`;
  }
  browser=useWebKit?await webkit.launch():await chromium.launch({executablePath:process.env.CHROME_BIN||'google-chrome'});

  const page=await browser.newPage({ignoreHTTPSErrors:true,viewport:{width:393,height:850}});page.on('pageerror',e=>{errors.push(e.message);console.error('Page error:',e.message);});
  // Static assets come from the disposable copy; PHP still handles all portal requests.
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
  const serviceForm=()=>page.locator('form').filter({has:page.locator('input[name=client_id][value]:not([value=""])')}).filter({has:page.locator('[data-role-editor]')});
  const save=async(form,button)=>{
    if(await form.locator('[data-role-picker][open]').count())await page.keyboard.press('Escape');
    const response=page.waitForResponse(r=>r.request().method()==='POST'&&r.url().includes('index.php'));
    await button.click();const res=await response;const data=await res.json();assert.equal(res.status(),200,JSON.stringify(data));
    await page.waitForFunction(()=>!document.querySelector('form[aria-busy="true"]'));
  };
  await page.goto(base+'?page=system');let form=serviceForm();await form.locator('xpath=..').evaluate(el=>el.open=true);
  const client=await form.locator('[name=client_id]').inputValue();
  await form.locator('[data-role-editor]').evaluate(el=>el.open=true);
  for(const [name,key] of [['Verwaltung','APP_ADMIN'],['Lesen','APP_VIEWER']]){
    await form.getByRole('button',{name:'Rolle hinzufügen',exact:true}).click();
    const row=form.locator('[data-role-row]').last();await row.locator('[data-role-label]').fill(name);
    assert.match(await row.locator('[data-role-value]').inputValue(),/^ROLE_/,'SAML key was not generated');
    await row.locator('details').evaluate(el=>el.open=true);await row.locator('[data-role-value]').fill(key);
  }
  await form.locator('[name=service_roles_enabled]').check();
  await save(form,form.getByRole('button',{name:'Speichern',exact:true}));
  form=serviceForm();await form.locator('xpath=..').evaluate(el=>el.open=true);
  const serviceRole=form.locator('[name="service_roles[2][]"][value=APP_ADMIN]');
  const grant=form.locator('[name="initial_users[]"][value="2"]');
  await grant.uncheck();assert(await serviceRole.locator('xpath=ancestor::details[1]').isHidden(),'Role dropdown remained visible without access');assert(await serviceRole.isDisabled(),'Role values remained enabled without access');
  await grant.check();await serviceRole.locator('xpath=ancestor::details[1]').locator('summary').click();await serviceRole.check();
  await form.locator('[name="service_roles[2][]"][value=APP_VIEWER]').check();
  assert.equal(await serviceRole.locator('xpath=ancestor::details[1]').locator('[data-role-caption]').innerText(),'2 Rollen','Multiple roles were not represented compactly');
  await page.keyboard.press('Escape');assert(await serviceRole.locator('xpath=ancestor::details[1]').evaluate(el=>!el.open),'Escape did not close role dropdown');

  await save(form,form.getByRole('button',{name:'Speichern',exact:true}));
  form=serviceForm();await form.locator('xpath=..').evaluate(el=>el.open=true);
  const adminRow=form.locator('[data-role-row]').filter({has:page.locator('[data-role-value][value=APP_ADMIN]')});
  assert(await adminRow.getByRole('button',{name:'Rolle entfernen',exact:true}).isDisabled(),'Assigned role was removable');
  assert(await adminRow.locator('[data-role-value]').evaluate(el=>el.readOnly),'Stored SAML key became editable');
  await adminRow.locator('[data-role-label]').fill('Administration');
  await save(form,form.getByRole('button',{name:'Speichern',exact:true}));
  form=serviceForm();await form.locator('xpath=..').evaluate(el=>el.open=true);
  await form.getByRole('button',{name:'Rolle hinzufügen',exact:true}).click();
  const unused=form.locator('[data-role-row]').last();await unused.locator('[data-role-label]').fill('Temporäre Rolle');
  await save(form,form.getByRole('button',{name:'Speichern',exact:true}));
  form=serviceForm();await form.locator('xpath=..').evaluate(el=>el.open=true);
  await form.locator('[data-role-row]').filter({has:page.locator('[data-role-value][value=ROLE_TEMPORARE_ROLLE]')}).getByRole('button',{name:'Rolle entfernen',exact:true}).click();
  await save(form,form.getByRole('button',{name:'Speichern',exact:true}));
  assert.equal(await serviceForm().locator('[data-role-row]').count(),2,'Role removal was not saved');
  form=serviceForm();await form.locator('xpath=..').evaluate(el=>el.open=true);
  for(const width of [320,393,768,1440]){
    await page.setViewportSize({width,height:850});
    assert(await page.evaluate(()=>document.documentElement.scrollWidth<=document.documentElement.clientWidth),'Role editor overflows viewport');
  }
  await page.setViewportSize({width:393,height:850});
  if(process.env.ROLE_UI_SCREENSHOT){
    await page.evaluate(()=>document.querySelectorAll('[data-toast-container] button').forEach(button=>button.click()));
    await serviceForm().locator('[data-role-editor]').screenshot({path:process.env.ROLE_UI_SCREENSHOT});
  }
  const rejected=await page.evaluate(async ({base,client})=>{
    const csrf=document.querySelector('[name=csrf]').value;
    return (await fetch(base+'?page=team',{method:'POST',headers:{'X-Portal-Async':'1'},body:new URLSearchParams({csrf,action:'client_access',client_id:client,role_assignments_present:'1'})})).status;
  },{base,client});assert.equal(rejected,422,'Truncated role form changed grants');
  await page.goto(base+'?page=team');
  const memberInline=()=>page.locator('article').filter({hasText:'member@example.org'}).locator('form').filter({has:page.locator('[name=action][value=account_role]')});
  assert(await memberInline().locator('[name=role]').isVisible(),'Account role must be editable directly in the list');
  for(const role of ['admin','user']){
    await memberInline().locator('[name=role]').selectOption(role);
    await save(memberInline(),memberInline().getByRole('button',{name:'Speichern',exact:true}));
    await page.goto(base+'?page=team');assert.equal(await memberInline().locator('[name=role]').inputValue(),role,'Inline role was not persisted');
  }
  const own=page.locator('article').filter({has:page.locator('a[href="?page=profile"]')});
  assert.equal(await own.getByRole('button',{name:'Löschen',exact:true}).count(),0,'Own delete action became visible');
  await own.getByRole('button',{name:'Bearbeiten',exact:true}).click();
  let selfDialog=page.locator('#team-dialog');
  for(const name of ['admin','active'])assert(await selfDialog.locator(`input[type=checkbox][name="${name}"]`).isDisabled(),'Own access protection missing');
  assert(await selfDialog.locator('[name=email]').evaluate(el=>el.readOnly),'Own email bypassed profile confirmation');
  for(const name of ['first_name','last_name','username','email'])assert(await selfDialog.locator(`[name="${name}"]`).isHidden(),'Own identity field remained visible');
  const selfRole=selfDialog.locator(`[data-role-tool="${client}"][value=APP_VIEWER]`);await selfRole.locator('xpath=ancestor::details[1]').locator('summary').click();
  // WebKit can focus the enclosing native dialog between mousedown and checkbox click.
  await selfDialog.evaluate(el=>el.dispatchEvent(new FocusEvent('focusin',{bubbles:true})));
  assert(await selfRole.locator('xpath=ancestor::details[1]').evaluate(el=>el.open),'Container focus prematurely closed role selection');
  await selfRole.locator('xpath=..').click();assert(await selfRole.isChecked(),'Role label click did not select own service role');
  await save(selfDialog.locator('form'),selfDialog.getByRole('button',{name:'Änderungen speichern',exact:true}));
  await page.goto(base+'?page=team');await own.getByRole('button',{name:'Bearbeiten',exact:true}).click();selfDialog=page.locator('#team-dialog');
  assert(await selfDialog.locator(`[data-role-tool="${client}"][value=APP_VIEWER]`).isChecked(),'Own service role was not saved');
  const rejectedSelfChanges=await page.evaluate(async base=>{
    const form=document.querySelector('#team-dialog form'), statuses=[];
    for(const field of ['admin','active','email']){
      const data=new FormData(form);if(field==='email')data.set(field,'changed@example.org');else data.delete(field);
      statuses.push((await fetch(base+'?page=team',{method:'POST',headers:{'X-Portal-Async':'1'},body:data})).status);
    }
    return statuses;
  },base);assert.deepEqual(rejectedSelfChanges,[422,422,422],'Self-edit bypassed portal access or email protections');
  await selfDialog.getByRole('button',{name:'Schließen',exact:true}).click();await page.waitForFunction(()=>!document.querySelector('#team-dialog').open);
  const edit=page.locator('article').filter({hasText:'member@example.org'}).getByRole('button',{name:'Bearbeiten',exact:true});await edit.click();
  let dialog=page.locator('#team-dialog');let role=dialog.locator(`[data-role-tool="${client}"][value=APP_ADMIN]`);
  assert(await role.isChecked(),'Service editor assignment missing in account dialog');
  for(const name of ['admin','active'])assert.equal(await dialog.locator(`input[type=checkbox][name="${name}"]`).isDisabled(),false,'Own-account constraints leaked into another account');
  assert.equal(await dialog.locator('[name=email]').evaluate(el=>el.readOnly),false);
  for(const name of ['first_name','last_name','username','email'])assert(await dialog.locator(`[name="${name}"]`).isVisible(),'Identity fields stayed hidden for another account');
  assert.equal(await dialog.locator('[name=admin]').isChecked(),false,'Service role changed portal admin');
  await role.locator('xpath=ancestor::details[1]').locator('summary').click();await role.uncheck();await dialog.locator(`[data-role-tool="${client}"][value=APP_VIEWER]`).check();
  await save(dialog.locator('form'),dialog.getByRole('button',{name:'Änderungen speichern',exact:true}));
  await page.goto(base+'?page=team');
  let grants=page.locator('#service-access form').filter({has:page.locator(`input[name=client_id][value="${client}"]`)});
  await grants.locator('xpath=..').evaluate(el=>el.open=true);
  assert(await grants.locator('[name="service_roles[2][]"][value=APP_VIEWER]').isChecked(),'Account editor assignment missing in service access');
  assert.equal(await grants.locator('[name="service_roles[2][]"][value=APP_ADMIN]').isChecked(),false);
  const viewer=grants.locator('[name="service_roles[2][]"][value=APP_VIEWER]');await viewer.locator('xpath=ancestor::details[1]').locator('summary').click();await viewer.locator('xpath=..').click();assert.equal(await viewer.isChecked(),false,'Clicking a role label did not update selection');
  await save(grants,grants.getByRole('button',{name:'Freigaben speichern',exact:true}));
  await page.goto(base+'?page=team');await edit.click();dialog=page.locator('#team-dialog');assert.equal(await dialog.locator('[data-role-tool]:checked').count(),0,'Explicit empty roles not saved');
  await dialog.getByRole('button',{name:'Schließen',exact:true}).click();await page.waitForFunction(()=>!document.querySelector('#team-dialog').open);
  await page.getByRole('button',{name:'Konto',exact:true}).click();dialog=page.locator('#team-dialog');assert.equal(await dialog.locator('[data-role-tool]:checked').count(),0,'New account inherited previous account roles');
  await dialog.locator('[name=first_name]').fill('New');await dialog.locator('[name=username]').fill('new-member');await dialog.locator('[name=email]').fill('new-member@example.org');await dialog.locator('[name=active]').uncheck();await dialog.locator(`[name="tools[]"][value="${client}"]`).check();
  role=dialog.locator(`[data-role-tool="${client}"][value=APP_VIEWER]`);await role.locator('xpath=ancestor::details[1]').locator('summary').click();await role.check();
  await save(dialog.locator('form'),dialog.getByRole('button',{name:'Konto anlegen',exact:true}));
  await page.goto(base+'?page=team');await page.locator('article').filter({hasText:'new-member@example.org'}).getByRole('button',{name:'Bearbeiten',exact:true}).click();
  assert(await page.locator(`#team-dialog [data-role-tool="${client}"][value=APP_VIEWER]`).isChecked(),'New account role not saved');
  for(const width of [320,393,768,1440]){
    await page.setViewportSize({width,height:850});assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Role form overflows viewport');
    const picker=page.locator('#team-dialog [data-role-picker]').first();await picker.locator('summary').click();
    await page.waitForFunction(()=>{const panel=document.querySelector('#team-dialog [data-role-picker][open] .dropdown-menu');if(!panel)return false;const r=panel.getBoundingClientRect();return r.left>=0&&r.right<=document.documentElement.clientWidth+1&&r.top>=0&&r.bottom<=innerHeight+1;});
    const choice=picker.locator('[value=APP_VIEWER]');await choice.uncheck();await choice.check();
    await page.keyboard.press('Escape');assert(await page.locator('#team-dialog').evaluate(el=>el.open),'Role Escape closed account dialog');
  }

  const guestContext=await browser.newContext({ignoreHTTPSErrors:true});await guestContext.route('**/*',serveAssets);const guest=await guestContext.newPage();await guest.goto(base);
  await guest.fill('[name=username]','member');await guest.fill('[name=password]','test-only-password');await guest.getByRole('button',{name:'Anmelden',exact:true}).click();
  await guest.locator('a[href="?page=profile"]').waitFor({state:'attached'});
  const denied=await guest.evaluate(async ({base,client})=>{
    const csrf=document.querySelector('[name=csrf]').value;
    return (await fetch(base+'?page=team',{method:'POST',headers:{'X-Portal-Async':'1'},body:new URLSearchParams({csrf,action:'client_access',client_id:client,role_assignments_present:'1','users[]':'2','service_roles[2][]':'APP_ADMIN',role_form_complete:'1'})})).status;
  },{base,client});assert.equal(denied,403,'Regular member changed service roles');await guestContext.close();
  assert.deepEqual(errors,[]);assert(!logs.join('').includes('Fatal error'));
  console.log('PASS role catalog opt-in, service/account/grant editors, async persistence, empty roles, new accounts and mobile layouts');
 }catch(e){console.error('Browser errors:',errors);console.error(logs.join('').slice(-2200));throw e;}
 finally{await browser?.close();if(tlsServer){tlsServer.closeAllConnections?.();await new Promise(resolve=>tlsServer.close(resolve));}server?.kill();await rm(root,{recursive:true,force:true});}
})().catch(e=>{console.error(e);process.exit(1);});
