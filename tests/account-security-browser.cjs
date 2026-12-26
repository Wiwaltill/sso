const {chromium}=require('playwright');
const https=require('node:https'),http=require('node:http'),net=require('node:net');
const {mkdtemp,cp,writeFile,readFile,rm}=require('node:fs/promises');
const {tmpdir}=require('node:os');const {join}=require('node:path');
const {spawn,execFileSync}=require('node:child_process');const assert=require('node:assert/strict');
const decodeQr=require('jsqr');
(async()=>{
 const root=await mkdtemp(join(tmpdir(),'portal-account-security-'));let server,tls,browser;const errors=[];
 try{
  await cp('src',join(root,'src'),{recursive:true});await cp('public',join(root,'public'),{recursive:true});
  execFileSync(process.env.PHP||'php',['tests/auth-ui-fixture.php',root]);
  const listener=net.createServer();await new Promise(r=>listener.listen(0,'127.0.0.1',r));const port=listener.address().port;await new Promise(r=>listener.close(r));
  await writeFile(join(root,'router.php'),`<?php $_SERVER['HTTPS']='on';if(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)==='/expire-stepup'){session_name('production_portal');session_start();unset($_SESSION['mfa_verified']);header('Location: index.php?page=profile',true,303);return;}if(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)!=='/index.php'){http_response_code(404);exit;}require __DIR__.'/public/index.php';`);
  server=spawn(process.env.PHP||'php',['-S',`127.0.0.1:${port}`,'-t',join(root,'public'),join(root,'router.php')]);
  server.stdout.on('data',()=>{});server.stderr.on('data',()=>{});
  execFileSync('openssl',['req','-x509','-newkey','rsa:2048','-nodes','-days','1','-subj','/CN=localhost','-keyout',join(root,'tls.key'),'-out',join(root,'tls.crt')],{stdio:'ignore'});
  tls=https.createServer({key:await readFile(join(root,'tls.key')),cert:await readFile(join(root,'tls.crt'))},(req,res)=>{
   const upstream=http.request({hostname:'127.0.0.1',port,path:req.url,method:req.method,headers:req.headers},reply=>{res.writeHead(reply.statusCode,reply.headers);reply.pipe(res)});
   upstream.on('error',()=>{res.writeHead(502);res.end()});req.pipe(upstream);
  });await new Promise(r=>tls.listen(0,'127.0.0.1',r));const base=`https://localhost:${tls.address().port}/index.php`;
  await writeFile(join(root,'config.local.php'),`<?php return ['portal_url'=>'${base}','apps'=>[]];`);
  for(let i=0;i<80;i++){try{await fetch(`http://127.0.0.1:${port}/index.php`);break}catch{if(i===79)throw Error('PHP server unavailable');await new Promise(r=>setTimeout(r,100))}}
  browser=await chromium.launch({executablePath:process.env.CHROME_BIN||(process.platform==='darwin'?'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome':'google-chrome')});
  const create=async(javaScriptEnabled=true)=>{
   const context=await browser.newContext({ignoreHTTPSErrors:true,javaScriptEnabled});
   await context.route(/\.(?:css|js|png|svg|woff2?)(?:\?.*)?$/,async route=>{await route.fulfill({path:join(root,'public',new URL(route.request().url()).pathname)})});
   const page=await context.newPage();page.on('pageerror',error=>errors.push(error.message));return page;
  };
  const page=await create();const cdp=await page.context().newCDPSession(page);await cdp.send('WebAuthn.enable');
  await cdp.send('WebAuthn.addVirtualAuthenticator',{options:{protocol:'ctap2',transport:'internal',hasResidentKey:true,hasUserVerification:true,isUserVerified:true,automaticPresenceSimulation:true}});
  const login=async (page,remember=false)=>{
   await page.goto(base);await page.fill('[name=username]','fixture');await page.fill('[name=password]','test-only-password');if(remember)await page.check('[name=remember]',{force:true});await page.getByRole('button',{name:'Anmelden',exact:true}).click({force:true});
  };
  await login(page);await page.getByRole('link',{name:'Kontoeinstellungen'}).waitFor();
  await page.goto(base+'?page=profile');
  await page.getByText('Passkey hinzufügen',{exact:true}).click();
  const keyForm=page.locator('form').filter({has:page.locator('[data-passkey]')});await keyForm.locator('[name=password]').fill('test-only-password');
  await keyForm.getByRole('button',{name:'Passkey einrichten'}).click();await page.getByText('Wiederherstellungscodes sicher aufbewahren').waitFor();
  const codes=await page.locator('.alert-warning code').allTextContents();assert.equal(codes.length,10);
  assert(await page.getByText('Anwendung: Produktionsportal',{exact:false}).count(),'Passkey registration context missing');
  assert(await page.locator('time[datetime]').count(),'Passkey registration time missing');
  const download=page.waitForEvent('download');await page.getByRole('button',{name:'Als TXT herunterladen'}).click();
  const file=await download;assert.equal(file.suggestedFilename(),'produktionsportal-wiederherstellungscodes.txt');
  const backup=await readFile(await file.path(),'utf8');for(const code of codes)assert(backup.includes(code),'Backup download omitted a recovery code');
  await page.goto(base+'?page=logout');await page.getByRole('button',{name:'Überall abmelden',exact:true}).click();await page.getByRole('link',{name:'Erneut anmelden'}).waitFor();
  await page.getByRole('link',{name:'Erneut anmelden'}).click();
  await page.locator('form[data-portal-login] [name=csrf]').waitFor({state:'attached'});
  const directLogin=async wrongHandle=>page.evaluate(async({base,wrongHandle})=>{
    const encode=value=>btoa(String.fromCharCode(...new Uint8Array(value))).replace(/\+/g,'-').replace(/\//g,'_').replace(/=+$/,'');
    const decode=value=>Uint8Array.from(atob(value.replace(/-/g,'+').replace(/_/g,'/')),c=>c.charCodeAt(0));
    const csrf=document.querySelector('[name=csrf]').value;
    const optionResponse=await fetch(base,{method:'POST',headers:{'X-Portal-Async':'1'},body:new URLSearchParams({csrf,action:'passkey_login_options'})});
    const options=await optionResponse.json();if(optionResponse.status!==200)throw Error('Passkey options failed: '+JSON.stringify(options));
    const publicKey=options.options.publicKey;publicKey.challenge=decode(publicKey.challenge);
    const credential=await navigator.credentials.get({publicKey});
    const response=await fetch(base,{method:'POST',headers:{'X-Portal-Async':'1'},body:new URLSearchParams({csrf,action:'passkey_login_verify',rawId:encode(credential.rawId),clientDataJSON:encode(credential.response.clientDataJSON),authenticatorData:encode(credential.response.authenticatorData),signature:encode(credential.response.signature),userHandle:wrongHandle?'aW52YWxpZA':encode(credential.response.userHandle)})});
    return {status:response.status,data:await response.json()};
  },{base,wrongHandle});
  assert.equal((await directLogin(true)).status,403,'Wrong resident user handle must fail');
  const primary=await directLogin(false);assert.equal(primary.status,200,JSON.stringify(primary.data));
  await page.goto(base);await page.getByRole('link',{name:'Kontoeinstellungen'}).waitFor();
  await page.goto(base+'?page=logout');await page.getByRole('button',{name:'Überall abmelden',exact:true}).click();await page.getByRole('link',{name:'Erneut anmelden'}).waitFor();
  await page.getByRole('link',{name:'Erneut anmelden'}).click();assert.equal(await page.locator('form[data-portal-login]').evaluate(f=>typeof f.action),'object','Named action control must be present in this regression');await page.getByRole('button',{name:'Mit Passkey anmelden',exact:true}).click();await page.getByRole('link',{name:'Kontoeinstellungen'}).waitFor();
  await page.goto(base+'?page=logout');await page.getByRole('button',{name:'Überall abmelden',exact:true}).click();await page.getByRole('link',{name:'Erneut anmelden'}).waitFor();
  await page.getByRole('link',{name:'Erneut anmelden'}).click();await page.fill('[name=username]','fixture');await page.fill('[name=password]','test-only-password');await page.getByRole('button',{name:'Anmelden',exact:true}).click({force:true});
  await page.locator('[name=action][value=mfa_verify]').waitFor({state:'attached'});assert.equal(await page.getByRole('link',{name:'Kontoeinstellungen'}).count(),0,'Password alone must not authenticate');
  const failedReply=page.waitForResponse(r=>r.request().method()==='POST');await page.fill('[name=code]','invalid');await page.getByRole('button',{name:'Anmeldung bestätigen',exact:true}).click();assert.match((await (await failedReply).json()).message,/Code ist ungültig/);
  assert.equal(await page.locator('[data-passkey]').count(),0,'Password second factor must not offer a passkey');
  const deniedPasskey=await page.evaluate(async base=>(await fetch(base,{method:'POST',headers:{'X-Portal-Async':'1'},body:new URLSearchParams({csrf:document.querySelector('[name=csrf]').value,action:'passkey_options'})})).status,base);
  assert.equal(deniedPasskey,400,'Retired passkey second-factor API must reject the request');
  await page.fill('[name=code]',codes[1]);await page.getByRole('button',{name:'Anmeldung bestätigen',exact:true}).click();await page.getByRole('link',{name:'Kontoeinstellungen'}).waitFor();
  const second=await create(false);await login(second,true);await second.locator('[name=code]').waitFor();await second.fill('[name=code]',codes[0]);await second.getByRole('button',{name:'Anmeldung bestätigen',exact:true}).click({force:true});await second.getByRole('link',{name:'Kontoeinstellungen'}).waitFor();
  await page.goto(base);assert.equal(await page.getByText('Diese Sitzung',{exact:true}).count(),1);
  await page.getByRole('button',{name:'Alle anderen Sitzungen abmelden'}).click();await page.waitForFunction(()=>!document.querySelector('[aria-busy=true]'));
  await second.goto(base);await second.locator('[name=username]').waitFor();assert(!(await second.context().cookies()).some(c=>c.name==='production_portal_remember'),'Revoked device must lose its remembered login');
  for(const width of [320,393,768,1440]){await page.setViewportSize({width,height:900});assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Dashboard overflows viewport')}
  await page.goto(base+'?page=profile');await page.evaluate(()=>window.asyncEnrollmentMarker=true);await page.getByText('Authenticator-App einrichten',{exact:true}).click();
  const setup=page.locator('form').filter({has:page.locator('[name=action][value=mfa_setup]')});await setup.locator('[name=password]').fill('test-only-password');await setup.getByRole('button',{name:'Einrichtung starten'}).click();await page.locator('[name=action][value=mfa_activate]').waitFor({state:'attached'});
  const enrollment=page.locator('form').filter({has:page.locator('[name=action][value=mfa_activate]')});
  const secret=(await enrollment.locator('code').textContent()).trim();
  assert.equal(await page.evaluate(()=>window.asyncEnrollmentMarker),true,'Starting TOTP must not reload the page');
  const qr=enrollment.locator('[data-totp-qr]');await qr.waitFor({state:'visible'});
  assert.match(await qr.getAttribute('src'),/^data:image\/gif;base64,/,'QR must be generated locally rather than requested from an image service');
  await qr.evaluate(image=>image.decode());
  const pixels=await qr.evaluate(image=>{const canvas=document.createElement('canvas');canvas.width=image.naturalWidth;canvas.height=image.naturalHeight;const context=canvas.getContext('2d');context.drawImage(image,0,0);return {data:Array.from(context.getImageData(0,0,canvas.width,canvas.height).data),width:canvas.width,height:canvas.height};});
  const decoded=decodeQr(Uint8ClampedArray.from(pixels.data),pixels.width,pixels.height);assert(decoded,'Displayed QR must be independently decodable');
  const uri=new URL(decoded.data);assert.equal(uri.protocol,'otpauth:');assert.equal(uri.hostname,'totp');assert.equal(uri.searchParams.get('secret'),secret);assert.equal(uri.searchParams.get('algorithm'),'SHA1');assert.equal(uri.searchParams.get('digits'),'6');assert.equal(uri.searchParams.get('period'),'30');assert(decodeURIComponent(uri.pathname).endsWith(':fixture'));
  for(const width of [320,393,768]){await page.setViewportSize({width,height:900});assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'TOTP QR overflows viewport');}
  const totp=offset=>{
   const alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';let bits='';for(const char of secret)bits+=alphabet.indexOf(char).toString(2).padStart(5,'0');
   const bytes=[];for(let i=0;i+8<=bits.length;i+=8)bytes.push(parseInt(bits.slice(i,i+8),2));
   const stamp=Buffer.alloc(8);stamp.writeBigUInt64BE(BigInt(Math.floor(Date.now()/30000)+offset));
   const hash=require('node:crypto').createHmac('sha1',Buffer.from(bytes)).update(stamp).digest();const position=hash[19]&15;
   return String((hash.readUInt32BE(position)&0x7fffffff)%1000000).padStart(6,'0');
  };
  await enrollment.locator('[name=code]').fill(totp(0));await enrollment.getByRole('button',{name:'Authenticator aktivieren'}).click();await page.getByText('Authenticator-App eingerichtet',{exact:true}).waitFor();
  const factorRow=page.getByText('Authenticator-App eingerichtet',{exact:true}).locator('..');assert.equal(await factorRow.getByRole('button',{name:'Authenticator deaktivieren',exact:true}).count(),1,'Deactivate button must share the connected row');
  assert.equal(await page.evaluate(()=>window.asyncEnrollmentMarker),true,'Activating TOTP must not reload the page');assert.equal(await page.locator('[data-totp-qr]').count(),0,'Enrollment QR must disappear after activation');
  const third=await create(false);await login(third);await third.locator('[name=code]').fill(totp(1));await third.getByRole('button',{name:'Anmeldung bestätigen',exact:true}).click({force:true});await third.getByRole('link',{name:'Kontoeinstellungen'}).waitFor();
  const forged=await page.evaluate(async base=>(await fetch(base,{method:'POST',headers:{'X-Portal-Async':'1'},body:new URLSearchParams({action:'mfa_disable'})})).status,base);assert.equal(forged,403);
  await page.goto(new URL('/expire-stepup',base).href);
  assert.equal(await page.getByRole('button',{name:'Mit Passkey bestätigen',exact:true}).count(),0,'Profile must not request passkey step-up');
  await page.getByRole('button',{name:'Wiederherstellungscodes erneuern',exact:true}).click();
  const recovery=page.locator('dialog[open] form');await recovery.locator('[name=password]').fill('test-only-password');
  assert.equal(await recovery.locator('[name=code]').count(),0,'Recovery renewal must require only the password');
  await recovery.getByRole('button',{name:'Wiederherstellungscodes erneuern',exact:true}).click();await page.getByText('Wiederherstellungscodes sicher aufbewahren').waitFor();
  await page.getByRole('button',{name:'Authenticator deaktivieren',exact:true}).click();
  const disable=page.locator('dialog[open] form');assert.equal(await disable.locator('[name=code]').count(),0);await disable.locator('[name=password]').fill('test-only-password');await disable.getByRole('button',{name:'Authenticator deaktivieren',exact:true}).click();await page.getByText('Authenticator-App einrichten',{exact:true}).waitFor();
  await page.getByRole('button',{name:'Entfernen',exact:true}).click();
  const remove=page.locator('dialog[open] form');assert.equal(await remove.locator('[name=code]').count(),0);await remove.locator('[name=password]').fill('test-only-password');await remove.getByRole('button',{name:'Passkey entfernen',exact:true}).click();await page.getByText('Noch nicht eingerichtet',{exact:true}).waitFor();
  assert.equal(errors.length,0,errors.join('\n'));
  console.log('PASS real passwordless WebAuthn with strict URLs, code-only password MFA, password-only factor management, recovery download and session revocation');
 }finally{await browser?.close();tls?.closeAllConnections();if(tls)await new Promise(r=>tls.close(r));server?.kill();await rm(root,{recursive:true,force:true})}
})().catch(error=>{console.error(error);process.exitCode=1});
