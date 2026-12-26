const {chromium}=require('playwright');const {mkdtemp,cp,writeFile,readFile,rm}=require('node:fs/promises');
const {spawn,execFileSync}=require('node:child_process');const {join}=require('node:path');const {tmpdir}=require('node:os');const assert=require('node:assert/strict');const http=require('node:http'),https=require('node:https'),net=require('node:net');
(async()=>{
 const root=await mkdtemp(join(tmpdir(),'portal-slo-'));let server,tls,browser;let bad=false,hits=0;const errors=[];
 try{
  await cp('src',join(root,'src'),{recursive:true});await cp('public',join(root,'public'),{recursive:true});
  execFileSync(process.env.PHP||'php',['tests/auth-ui-fixture.php',root]);
  const listener=net.createServer();await new Promise(r=>listener.listen(0,'127.0.0.1',r));const port=listener.address().port;await new Promise(r=>listener.close(r));
  await writeFile(join(root,'router.php'),`<?php $_SERVER['HTTPS']='on';if(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)==='/fixture-participant'){require __DIR__.'/src/local.php';require __DIR__.'/src/connected-services.php';session_name('production_portal');session_start();if(empty($_SESSION['user_id'])){http_response_code(403);exit;}ProductionPortal\\registerSamlParticipant(ProductionPortal\\portalDb(__DIR__),str_repeat('a',64),(int)$_SESSION['user_id'],'_fixture-session');header('Location: index.php');exit;}require __DIR__.'/public/index.php';`);
  server=spawn(process.env.PHP||'php',['-S',`127.0.0.1:${port}`,'-t',join(root,'public'),join(root,'router.php')]);server.stdout.on('data',()=>{});server.stderr.on('data',()=>{});
  execFileSync('openssl',['req','-x509','-newkey','rsa:2048','-nodes','-days','1','-subj','/CN=localhost','-keyout',join(root,'tls.key'),'-out',join(root,'tls.crt')],{stdio:'ignore'});
  tls=https.createServer({key:await readFile(join(root,'tls.key')),cert:await readFile(join(root,'tls.crt'))},(req,res)=>{const upstream=http.request({hostname:'127.0.0.1',port,path:req.url,method:req.method,headers:req.headers},reply=>{res.writeHead(reply.statusCode,reply.headers);reply.pipe(res)});upstream.on('error',()=>{res.writeHead(502);res.end()});req.pipe(upstream);});await new Promise(r=>tls.listen(0,'127.0.0.1',r));
  const base=`https://localhost:${tls.address().port}/index.php`;await writeFile(join(root,'config.local.php'),`<?php return ['portal_url'=>'${base}','apps'=>[]];`);
  const fixture=mode=>execFileSync(process.env.PHP||'php',['tests/saml-logout-fixture.php',root,mode],{encoding:'utf8'}).trim();
  browser=await chromium.launch({executablePath:process.env.CHROME_BIN||(process.platform==='darwin'?'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome':'google-chrome')});const context=await browser.newContext({ignoreHTTPSErrors:true});
  await context.route(/\.(?:css|js|png|svg|woff2?)(?:\?.*)?$/,route=>route.fulfill({path:join(root,'public',new URL(route.request().url()).pathname)}));
  const escape=value=>value.replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;');
  await context.route('https://wordpress.example.org/**',async route=>{
   const request=route.request(),url=new URL(request.url());
   const post=request.method()==='POST';const query=Object.fromEntries(post?new URLSearchParams(request.postData()):url.searchParams);
   await writeFile(join(root,'request.json'),JSON.stringify({post,query}));const reply=JSON.parse(fixture(bad?'bad':'reply'));++hits;
   const cookie='wp_session=; Path=/; Max-Age=0; Secure; HttpOnly; SameSite=Lax';
   if(reply.complete)return route.fulfill({status:200,headers:{'Set-Cookie':cookie},contentType:'text/html',body:'<h1>External session ended</h1>'});
   if(!reply.post)return route.fulfill({status:302,headers:{location:reply.url,'Set-Cookie':cookie},body:''});
   return route.fulfill({status:200,headers:{'Set-Cookie':cookie},contentType:'text/html',body:`<form method="post" action="${escape(reply.url)}"><input name="SAMLResponse" value="${escape(reply.payload)}"><input name="RelayState" value="${escape(reply.relay)}"><button>Weiter</button></form><script>document.forms[0].submit()</script>`});
  });
  const page=await context.newPage();page.on('pageerror',error=>errors.push(error.message));
  const login=async()=>{await page.goto(base+'?login=1');await page.fill('[name=username]','fixture');await page.fill('[name=password]','test-only-password');await page.getByRole('button',{name:'Anmelden',exact:true}).click();await page.getByRole('link',{name:'Kontoeinstellungen'}).waitFor();await page.goto(new URL('/fixture-participant',base).href);await context.addCookies([{name:'wp_session',value:'fixture',url:'https://wordpress.example.org/',secure:true,httpOnly:true,sameSite:'Lax'}]);};
  for(const binding of ['redirect','post']){fixture(binding);await login();await page.goto(base+'?page=logout');await page.getByRole('button',{name:'Überall abmelden',exact:true}).click();await page.getByRole('heading',{name:'Du bist abgemeldet.',exact:true}).waitFor();assert(!(await context.cookies('https://wordpress.example.org')).some(cookie=>cookie.name==='wp_session'));}
  fixture('redirect');await login();
  // Follow local redirects explicitly: Playwright does not re-route a redirected mock-domain request.
  let originReply=await context.request.get(fixture('start'),{maxRedirects:0});assert.equal(originReply.status(),303);
  originReply=await context.request.get(originReply.headers().location,{maxRedirects:0});assert.equal(originReply.status(),303);
  assert(originReply.headers().location.startsWith('https://wordpress.example.org/'));await page.goto(originReply.headers().location);await page.getByRole('heading',{name:'External session ended'}).waitFor();await page.goto(base);await page.getByRole('link',{name:'Erneut anmelden'}).waitFor();
  await login();bad=true;await page.goto(base+'?page=logout');await page.getByRole('button',{name:'Überall abmelden',exact:true}).click();await page.getByText('Die SAML-Abmeldeantwort gehört nicht zu diesem Vorgang.',{exact:true}).waitFor();assert(hits>=4);assert.deepEqual(errors,[]);
  console.log('PASS external SAML logout: signed Redirect/POST, cookie bridge, SP-initiated flow and wrong-response rejection');
 }finally{await browser?.close();tls?.closeAllConnections();if(tls)await new Promise(r=>tls.close(r));server?.kill();await rm(root,{recursive:true,force:true})}
})().catch(error=>{console.error(error);process.exit(1)});
