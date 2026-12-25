const fs=require('fs');const vm=require('vm');
for(const account of [null,{id:7,username:'test',first_name:'Test',last_name:'Person',email:'test@example.org',active:1,admin:1,tools:['planner']}]) {
 let click;let opened=false;
 const fields=Object.fromEntries(['id','username','first_name','last_name','email','active','admin','production-cloud'].map(n=>[n,{}]));
 const title={};const label={};
 const tools=[{value:'planner'},{value:'cloud'}];
 const dialog={id:'team-dialog',showModal(){opened=true},querySelector(s){return s==='form'?{elements:fields,reset(){},querySelectorAll(s){return s==='input[name="tools[]"]'?tools:[]}}:s==='h2'?title:label}};
 const trigger={dataset:{openDialog:'team-dialog',...(account?{account:JSON.stringify(account)}:{})},addEventListener(e,fn){click=fn}};
 vm.runInNewContext(fs.readFileSync('public/account-ui.js','utf8'),{window:{},document:{getElementById:()=>dialog,querySelectorAll:s=>s==='[data-open-dialog]'?[trigger]:[],querySelector:()=>null}});
 click();if(!opened)throw Error('Dialog did not open');
 if(fields.admin.checked!==Boolean(account?.admin))throw Error('Wrong administrator role');
 if(tools[0].checked!==Boolean(account?.tools?.includes('planner'))||tools[1].checked)throw Error('Wrong tool assignments');
 if(fields.email.required!==!account)throw Error('Wrong email requirement');
 if(fields.id.disabled!==!account)throw Error('Wrong account identity handling');
 console.log('PASS '+(account?'edit account':'new account')+' dialog without password field');
}
const template=fs.readFileSync('public/index.php','utf8');if(!template.includes('account-ui.js?v='))throw Error('Missing cache version');
console.log('PASS account script cache version');

(async () => {
    for (const reduced of [true, false]) {
        let closed = 0;
        let animated = 0;
        let finish;
        const finished = new Promise(resolve => { finish = resolve; });
        const dialog = {
            open: true,
            classList: { contains: () => true },
            close() { this.open = false; closed++; },
            animate() { animated++; return { finished }; },
        };
        const context = vm.createContext({
            dialog,
            window: { matchMedia: () => ({ matches: reduced }) },
            document: { querySelectorAll: () => [], querySelector: () => null },
        });
        vm.runInContext(fs.readFileSync('public/account-ui.js', 'utf8'), context);
        vm.runInContext('closeAccountDialog(dialog); closeAccountDialog(dialog);', context);
        if (reduced) {
            if (animated !== 0 || closed !== 1) throw Error('Reduced motion must close immediately');
        } else {
            if (animated !== 1 || closed !== 0) throw Error('Close must wait for one animation');
            finish();
            await new Promise(resolve => setImmediate(resolve));
            if (closed !== 1) throw Error('Animation must complete dialog close');
        }
        console.log('PASS dialog close ' + (reduced ? 'with reduced motion' : 'with animation'));
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
