const fs=require('fs');const vm=require('vm');
for(const account of [null,{id:7,username:'test',first_name:'Test',last_name:'Person',email:'test@example.org',active:1}]) {
 let click;let opened=false;
 const fields=Object.fromEntries(['id','username','first_name','last_name','email','active','production-cloud'].map(n=>[n,{}]));
 const title={};const label={};
 const dialog={id:'team-dialog',showModal(){opened=true},querySelector(s){return s==='form'?{elements:fields,reset(){}}:s==='h2'?title:label}};
 const trigger={dataset:{openDialog:'team-dialog',...(account?{account:JSON.stringify(account)}:{})},addEventListener(e,fn){click=fn}};
 vm.runInNewContext(fs.readFileSync('public/account-ui.js','utf8'),{document:{getElementById:()=>dialog,querySelectorAll:s=>s==='[data-open-dialog]'?[trigger]:[],querySelector:()=>null}});
 click();if(!opened)throw Error('Dialog did not open');
 if(fields.email.required!==!account)throw Error('Wrong email requirement');
 if(fields.id.disabled!==!account)throw Error('Wrong account identity handling');
 console.log('PASS '+(account?'edit account':'new account')+' dialog without password field');
}
const template=fs.readFileSync('public/index.php','utf8');if(!template.includes('account-ui.js?v='))throw Error('Missing cache version');
console.log('PASS account script cache version');
