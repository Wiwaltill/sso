import fs from 'node:fs';
import { pathToFileURL } from 'node:url';
import { resolve } from 'node:path';
// Optional module path allows running with isolated test dependencies outside the repository.
const { Window } = await import(process.argv[2] ? pathToFileURL(resolve(process.argv[2])).href : 'happy-dom');
for(const success of [false,true]) {
 const w=new Window({url:'https://portal.example/index.php?page=system#email'});
 w.document.body.innerHTML='<main><form method="post" action="?page=system#email"><input name="csrf" value="csrf"><input name="mail_host" value="smtp.new.example"><input type="password" name="mail_password" value="not-forgotten"><button name="action" value="mail_test">Test</button></form><form><input name="other" value="unsaved"></form></main>';
 let calls=0;let sent;
 w.fetch=async (url,options)=>{calls++;sent=options.body;await new Promise(r=>setTimeout(r,5));return {ok:success,headers:{get:()=> 'application/json'},json:async()=>({message:success?'Testmail versendet':'Testmail fehlgeschlagen',csrf:'new',navigate:false})};};
 w.eval(fs.readFileSync('public/toast.js','utf8'));
 w.eval(fs.readFileSync('public/suite-ui.js','utf8'));
 w.eval(fs.readFileSync('public/async-forms.js','utf8'));
 const form=w.document.querySelector('form');const button=form.querySelector('button');
 form.dispatchEvent(new w.SubmitEvent('submit',{bubbles:true,cancelable:true,submitter:button}));
 form.dispatchEvent(new w.SubmitEvent('submit',{bubbles:true,cancelable:true,submitter:button}));
 await new Promise(r=>setTimeout(r,25));
 if(calls!==1||sent.get('action')!=='mail_test'||sent.get('mail_host')!=='smtp.new.example')throw Error('Wrong async submission');
 if(form.elements.mail_password.value!=='not-forgotten'||w.document.querySelector('[name=other]').value!=='unsaved')throw Error('Draft inputs lost');
 if(button.disabled||form.hasAttribute('aria-busy'))throw Error('Form remained blocked');
 if(!w.document.body.textContent.includes(success?'Testmail versendet':'Testmail fehlgeschlagen'))throw Error('Missing local feedback');
 console.log('PASS SMTP '+(success?'success':'failure')+' preserves fields and prevents duplicate submission');
 w.close();
}
{
 const w=new Window({url:'https://portal.example/index.php?page=system'});
 w.scrollTo=()=>{};
 w.document.body.innerHTML='<nav class="portal-navbar">Old</nav><main><form method="post" action="?page=system#services"><input name="csrf"><button name="action" value="service_delete">Delete</button></form><section id="email"><form method="post" action="?page=system#email"><input name="mail_host" value="unsaved-server"><input type="password" name="mail_password" value="unsaved-password"><button name="action" value="mail_settings">Save</button></form></section></main>';
 const old=w.document.querySelector('#email form');
 w.fetch=async (url,options)=>options?.method==='POST'?{ok:true,headers:{get:()=> 'application/json'},json:async()=>({message:'Deleted',destination:'index.php?page=system#services',csrf:'new'})}:{ok:true,text:async()=>'<nav class="portal-navbar">Updated</nav><main><section id="email"><form method="post" action="?page=system#email"><input name="mail_host" value="saved-server"><input type="password" name="mail_password"><button name="action" value="mail_settings">Save</button></form></section></main>'};
 w.eval(fs.readFileSync('public/toast.js','utf8'));
 w.eval(fs.readFileSync('public/suite-ui.js','utf8'));
 w.eval(fs.readFileSync('public/async-forms.js','utf8'));
 old.elements.mail_host.dispatchEvent(new w.Event('input',{bubbles:true}));
 const form=w.document.querySelector('form');
 form.dispatchEvent(new w.SubmitEvent('submit',{bubbles:true,cancelable:true,submitter:form.querySelector('button')}));
 await new Promise(r=>setTimeout(r,25));
 if(w.document.querySelector('#email form')!==old||old.elements.mail_host.value!=='unsaved-server'||old.elements.mail_password.value!=='unsaved-password')throw Error('Structural update destroyed another form draft');
 if(w.document.querySelector('nav').textContent!=='Updated'||!w.document.body.textContent.includes('Deleted'))throw Error('Missing updated navigation or feedback');
 console.log('PASS service deletion refresh preserves another form node and password');
 w.close();
}
{
 const w=new Window({url:'https://portal.example/index.php?page=team'});
 w.document.body.innerHTML='<form method="post" action="?page=team" data-delete-account="Test Person"><input name="id" value="2"><input name="confirm_delete" value="0"><button name="action" value="account_delete">Löschen</button></form>';
 w.eval(fs.readFileSync('public/account-ui.js','utf8'));
 let calls=0;let question='';w.PortalConfirm=async(title,text)=>{question=text;return false;};w.fetch=async()=>{calls++;throw Error('Cancelled deletion must never submit');};
 w.eval(fs.readFileSync('public/suite-ui.js','utf8'));
 w.eval(fs.readFileSync('public/async-forms.js','utf8'));
 const form=w.document.querySelector('form');
 form.dispatchEvent(new w.SubmitEvent('submit',{bubbles:true,cancelable:true,submitter:form.querySelector('button')}));
 await new Promise(resolve=>setTimeout(resolve,0));
 if(calls!==0||!question.includes('Test Person')||!question.includes('nicht rückgängig'))throw Error('Missing cancellable deletion confirmation');
 if(form.elements.confirm_delete.value!=='0')throw Error('Cancelled delete changed confirmation');
 console.log('PASS cancelling account deletion prevents submission');w.close();
}

{
 const w=new Window({url:'https://portal.example/index.php?page=team'});w.scrollTo=()=>{};
 const grant='<form method="post" action="?page=team#service-access"><input name="csrf"><input type="hidden" name="action" value="link_access"><input type="hidden" name="service_id" value="1"><button>Speichern</button></form>';
 w.document.body.innerHTML='<nav class="portal-navbar"></nav><main>'+grant+'<form id="draft"><input name="other" value="draft"></form></main>';
 const form=w.document.querySelector('form'),draft=w.document.querySelector('#draft');
 // Real browsers expose a named action control instead of the form URL property.
 Object.defineProperty(form,'action',{value:form.elements.namedItem('action')});let posts=0;
 w.fetch=async(url,options)=>{if(options.method==='POST'){posts++;if(new URL(url).pathname!=='/index.php'||new URL(url).search!=='?page=team')throw Error('Named control corrupted endpoint');return {ok:true,headers:{get:()=> 'application/json'},json:async()=>({message:'Freigaben gespeichert',csrf:'new',destination:'?page=team#service-access'})};}return {ok:true,text:async()=>'<nav class="portal-navbar"></nav><main>'+grant+'<form id="draft"><input name="other" value="server"></form></main>'};};
 w.eval(fs.readFileSync('public/toast.js','utf8'));w.eval(fs.readFileSync('public/suite-ui.js','utf8'));
 w.eval(fs.readFileSync('public/async-forms.js','utf8'));
 draft.querySelector('input').dispatchEvent(new w.Event('input',{bubbles:true}));
 form.dispatchEvent(new w.SubmitEvent('submit',{bubbles:true,cancelable:true,submitter:form.querySelector('button')}));await new Promise(r=>setTimeout(r,25));
 if(posts!==1||w.document.querySelector('#draft')!==draft||draft.querySelector('input').value!=='draft')throw Error('Link grant failed or lost another draft');
 console.log('PASS personal link grants ignore shadowed action property and preserve other drafts');w.close();
}
