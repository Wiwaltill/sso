const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
(async()=>{
 const source=fs.readFileSync(process.argv[2]||'public/session-watch.js','utf8');
 const documentListeners={},windowListeners={};let tick,clock=10000,calls=0,reloads=0,stopped=0,active=true;
 const document={visibilityState:'visible',querySelector:()=>({}),addEventListener:(name,fn)=>documentListeners[name]=fn};
 vm.runInNewContext(source,{document,window:{addEventListener:(name,fn)=>windowListeners[name]=fn},Date:{now:()=>clock},location:{href:'https://tool.example.org/?page=team',reload:()=>++reloads},setInterval:(fn,delay)=>{assert.equal(delay,30000);tick=fn;return 1},clearInterval:()=>++stopped,fetch:async(url,options)=>{++calls;assert.equal(options.credentials,'same-origin');assert.equal(options.redirect,'error');assert.equal(options.headers['X-Portal-Session-Check'],'1');return {ok:true,headers:{get:()=> 'application/json'},json:async()=>({active,sso:true})}}});
 await tick();assert.equal(calls,1);assert.equal(reloads,0);
 document.visibilityState='hidden';clock+=30000;await tick();assert.equal(calls,1,'Hidden tools must not poll');
 document.visibilityState='visible';active=false;await documentListeners.visibilitychange();assert.equal(calls,2);assert.equal(reloads,1,'Revoked tool must reload into its signed-out flow');
 await windowListeners.focus();assert.equal(calls,2,'Focus bursts must be coalesced');
 console.log('PASS visible-page session checks, bounded polling, same-origin requests and central logout reload');
})().catch(error=>{console.error(error);process.exit(1)});
