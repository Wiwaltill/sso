import fs from 'node:fs';
import {pathToFileURL} from 'node:url';
import {resolve} from 'node:path';
const {Window}=await import(process.argv[2]?pathToFileURL(resolve(process.argv[2])).href:'happy-dom');
const w=new Window({url:'https://portal.example.org/index.php'});
w.document.body.innerHTML='<button id="trigger">Löschen</button>';
w.eval(fs.readFileSync('public/account-ui.js','utf8'));
for(const choice of ['cancel','close','escape','ok']) {
 const promise=w.PortalConfirm('Konto löschen?','Test <script>unsafe</script>','Endgültig löschen');
 const dialog=w.document.querySelector('dialog');
 if(!dialog?.open||!dialog.classList.contains('portal-confirm'))throw Error('Missing branded dialog');
 if(dialog.querySelector('script'))throw Error('Confirmation must use safe text');
 if(await w.PortalConfirm('Duplicate','Duplicate'))throw Error('Concurrent dialog accepted');
 if(choice==='escape')dialog.dispatchEvent(new w.Event('cancel',{cancelable:true}));
 else dialog.querySelector('[data-confirm-'+choice+']').click();
 if((await promise)!==(choice==='ok'))throw Error('Wrong decision: '+choice);
 if(w.document.querySelector('dialog'))throw Error('Dialog not cleaned up');
 console.log('PASS portal confirmation '+choice);
}
// Exercise both real event handlers with a legacy form lacking data-delete-account.
w.document.body.innerHTML='<main><article><strong>Test Person</strong><form method="post" action="?page=team"><input name="id" value="2"><input name="confirm_delete" value="0"><button name="action" value="account_delete">Löschen</button></form></article></main>';
w.PortalToast=()=>{};
let submitted=[];
w.fetch=async (url,options)=>{submitted.push([options.body.get('action'),options.body.get('confirm_delete')]);return {ok:false,headers:{get:()=> 'application/json'},json:async()=>({message:'Test response'})};};
w.eval(fs.readFileSync('public/async-forms.js','utf8'));
const form=w.document.querySelector('form');
form.requestSubmit(form.querySelector('button'));
if(submitted.length || !w.document.querySelector('dialog[open]'))throw Error('Deletion reached transport before confirmation');
w.document.querySelector('[data-confirm-ok]').click();
await new Promise(resolve=>setTimeout(resolve,0));
if(submitted.length!==1||submitted[0][0]!=='account_delete'||submitted[0][1]!=='1')throw Error('Approved delete did not submit exactly once with confirmation');
if(form.elements.confirm_delete.value!=='0')throw Error('Confirmation was not reset');
console.log('PASS real confirmation and async handlers submit approved legacy forms exactly once');
w.close();
