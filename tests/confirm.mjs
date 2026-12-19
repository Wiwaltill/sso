import fs from 'node:fs';
import {pathToFileURL} from 'node:url';
import {resolve} from 'node:path';
const {Window}=await import(process.argv[2]?pathToFileURL(resolve(process.argv[2])).href:'happy-dom');
const w=new Window({url:'https://portal.example.org/index.php'});
w.document.body.innerHTML='<button id="trigger">Löschen</button>';
w.eval(fs.readFileSync('public/confirm.js','utf8'));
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
w.close();
