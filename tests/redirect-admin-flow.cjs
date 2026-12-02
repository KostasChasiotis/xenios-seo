// Dependency-free smoke tests of redirect editors, reviewed migration, and chain optimization.
const assert=require('node:assert/strict');
const fs=require('node:fs');const path=require('node:path');const vm=require('node:vm');
const script=fs.readFileSync(path.join(__dirname,'../assets/redirect-admin.js'),'utf8');
class Node {
 constructor(tag='div'){this.tag=tag;this.events={};this.disabled=false;this.hidden=false;this.value='';this._text='';this.children=[];this.attrs={};this.className='';}
 set textContent(value){this._text=String(value);this.children=[];}
 get textContent(){return this._text+this.children.map(c=>c.textContent).join('');}
 append(...nodes){this.children.push(...nodes);}
 setAttribute(key,value){this.attrs[key]=value;}
 addEventListener(key,fn){this.events[key]=fn;}
 fire(key){return this.events[key]?.({preventDefault(){}});}
 querySelectorAll(tag){return this.children.flatMap(n=>[...(n.tag===tag?[n]:[]),...n.querySelectorAll(tag)]);}
}
function mount(kind,respond){
 const actions=Object.fromEntries((kind==='migration'?['scan','apply','stop','download']:['scan','stop','optimize']).map(k=>[k,new Node('button')]));
 const roles=Object.fromEntries((kind==='migration'?['status','counts','report','domains','domain-list']:['status','counts','findings']).map(k=>[k,new Node()]));
 if(actions.apply)actions.apply.disabled=true;
 const editor=new Node(),code=new Node(),destination=new Node(),row=new Node(),query=new Node();code.value='301';
 editor.querySelector=s=>({'[name="code"]':code,'[name="destination"]':destination,'[data-role="destination"]':row,'[data-role="query"]':query}[s]);
 const root={dataset:{nonce:'nonce',endpoint:'/admin-ajax.php'},querySelector:s=>{const m=s.match(/data-(action|role)="([^"]+)"/);return (m[1]==='action'?actions:roles)[m[2]];}};
 const calls=[];let confirm=true;
 const document={readyState:'complete',querySelector:()=>editor,querySelectorAll:()=>[],getElementById:id=>id==='xseo-redirect-'+kind||kind==='chain'&&id==='xseo-chain-review'?root:null,createElement:tag=>new Node(tag)};
 const fetch=async(url,options)=>{const p=Object.fromEntries(options.body);calls.push(p);return respond(p);};
 vm.runInNewContext(script,{document,window:{confirm:()=>confirm},fetch,URLSearchParams,URL,Blob});
 return{actions,roles,calls,code,destination,row,query,confirm:v=>confirm=v};
}
const result=data=>({ok:true,json:async()=>({success:true,data})});
async function test(){
 let fail=false;const app=mount('migration',p=>{
   if(fail)return{ok:false,json:async()=>({success:false,data:{message:'failure'}})};
   const approved=JSON.parse(p.approved_origins).includes('https://old.test');
   return result({counts:{records:p.offset==='0'?1:0,[p.mode==='scan'?'ready':'imported']:1,portable_destinations:approved?2:1,external_query_disabled:approved?0:2},domains:{'https://old.test':{example:'https://old.test/new',relative:'/new',count:2}},issues:[],cursor:p.offset==='0'?0:4,offset:p.offset==='0'?100:0,done:p.offset!=='0'});
 });
 const {actions,roles,calls,code,destination,row,query}=app;
 assert.equal(destination.required,true);code.value='410';code.fire('change');assert.equal(row.hidden,true);assert.equal(query.hidden,true);assert.equal(destination.required,false);code.value='308';code.fire('change');assert.equal(row.hidden,false);assert.equal(destination.required,true);
 await actions.scan.fire('click');assert.equal(calls.length,2);assert.equal(calls[0].cursor,'0');assert.equal(calls[1].offset,'100');assert.equal(calls[0].nonce,'nonce');assert.equal(calls[0].approved_origins,'[]');assert.match(roles.counts.textContent,/External destinations \(query forwarding disabled for safety\): 4/);assert.equal(actions.apply.disabled,false);assert.match(roles.status.className,/is-info/);
 assert.equal(roles.domains.hidden,false);assert.match(roles['domain-list'].textContent,/4 sources/);const select=roles['domain-list'].querySelectorAll('select')[0];assert.equal(select.value,'external');select.value='relative';select.fire('change');assert.equal(actions.apply.disabled,true);await actions.apply.fire('click');assert.equal(calls.length,2);
 await actions.scan.fire('click');assert.equal(calls[2].approved_origins,'["https://old.test"]');assert.equal(calls[3].approved_origins,calls[2].approved_origins);assert.equal(actions.apply.disabled,false);
 app.confirm(false);await actions.apply.fire('click');assert.equal(calls.length,4);app.confirm(true);await actions.apply.fire('click');assert.equal(calls.length,6);assert.equal(calls[4].mode,'apply');assert.equal(calls[4].approved_origins,calls[2].approved_origins);assert.match(roles.counts.textContent,/imported: 2/);assert.match(roles.status.className,/is-success/);assert.equal(actions.apply.disabled,true);
 fail=true;await actions.scan.fire('click');assert.match(roles.status.textContent,/failure/);assert.match(roles.status.className,/is-error/);assert.equal(actions.scan.disabled,false);assert.equal(actions.apply.disabled,true);
 console.log('PASS: Redirect editor statuses, Rank Math cursor resume, domain review, changed-choice dry run, confirmation and visual feedback.');
 const plan=(id,hops,safe,error=false)=>({id,hops,safe,error,revision:String(id).repeat(64),steps:['/start','/middle','/end'],target:'/end',message:error?'Loop':safe?'Safe':'Review'});
 const chain=mount('chain',p=>{
   if(p.task==='scan')return result({items:p.cursor==='0'?[plan(1,2,true),plan(2,3,true),plan(3,2,false,true)]:[],scanned:p.cursor==='0'?50:1,patterns:1,aliases:0,cursor:p.cursor==='0'?50:51,done:p.cursor!=='0'});
   return result({results:JSON.parse(p.plans).map(x=>({id:x.id,saved:x.id===2,message:'Changed'}))});
 });
 await chain.actions.scan.fire('click');assert.equal(chain.calls.length,2);assert.match(chain.roles.counts.textContent,/Rules checked: 51/);assert.match(chain.roles.findings.textContent,/Error/);assert.equal(chain.roles.findings.querySelectorAll('button').length,2);assert.equal(chain.actions.optimize.disabled,false);
 chain.confirm(false);await chain.actions.optimize.fire('click');assert.equal(chain.calls.length,2);chain.confirm(true);await chain.actions.optimize.fire('click');const plans=JSON.parse(chain.calls[2].plans);assert.deepEqual(plans.map(x=>x.id),[2,1]);assert.match(chain.roles.status.textContent,/1 saved, 1 skipped/);assert.match(chain.roles.status.className,/is-warning/);assert.equal(chain.actions.optimize.disabled,true);assert.match(chain.roles.findings.textContent,/Changed/);
 console.log('PASS: Chain scan pagination, loop visualization, longest-first confirmed bulk optimization and stale-plan feedback.');
}
test().catch(e=>{console.error(e);process.exitCode=1;});
