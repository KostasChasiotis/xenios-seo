// Test the actual browser-side batch controller without WordPress or a browser.
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const path = require('node:path');
const script = fs.readFileSync(path.join(__dirname,'../assets/migration.js'),'utf8');
class Node {
    constructor(){this.events={};this.value='';this.textContent='';this.disabled=false;}
    addEventListener(type,fn){this.events[type]=fn;}
    fire(type){return this.events[type]?.();}
}
function mount(responder){
    const nodes={};
    const root={dataset:{endpoint:'/wp-admin/admin-ajax.php',nonce:'test'},querySelector:selector=>nodes[selector]??(nodes[selector]=new Node())};
    const source=root.querySelector('select');source.value='yoast';
    const requests=[];let confirm=true;
    vm.runInNewContext(script,{document:{getElementById:()=>root},window:{confirm:()=>confirm},URLSearchParams,fetch:async(url,request)=>{
        assert.equal(url,root.dataset.endpoint);assert.equal(request.credentials,'same-origin');assert.equal(request.method,'POST');
        const params=Object.fromEntries(request.body);requests.push(params);return responder(params,requests.length);
    }});
    return {nodes,source,requests,button:key=>root.querySelector(`[data-action="${key}"]`),status:root.querySelector('[data-role="status"]'),counts:root.querySelector('[data-role="counts"]'),report:root.querySelector('[data-role="report"]'),confirm:flag=>confirm=flag};
}
const result=(data)=>({ok:true,json:async()=>({success:true,data})});
(async()=>{
    const app=mount((p)=>result({done:p.kind!=='post'||p.cursor!=='0',cursor:p.cursor==='0'?50:70,counts:p.mode==='scan'?{ready:2,imported:0}:{ready:0,imported:2},details:['post #1: review']}));
    await app.button('apply').fire('click');assert.equal(app.requests.length,0,'Apply requires completed dry run');
    await app.button('scan').fire('click');assert.deepEqual(app.requests.map(p=>[p.kind,p.cursor]),[['post','0'],['post','50'],['term','0']]);
    assert.match(app.counts.textContent,/Fields ready to import: 6/);assert.equal(app.button('apply').disabled,false);assert.equal(app.button('download').disabled,false);
    assert.match(app.report.value,/review/);assert.match(app.status.textContent,/Dry run complete/);
    app.confirm(false);await app.button('apply').fire('click');assert.equal(app.requests.length,3,'Cancelled confirmation makes no requests');
    app.confirm(true);await app.button('apply').fire('click');assert.equal(app.requests.length,6);assert.ok(app.requests.slice(3).every(p=>p.mode==='apply'&&p.nonce==='test'));assert.match(app.counts.textContent,/Fields imported: 6/);
    assert.equal(app.button('apply').disabled,true,'Run another dry run before repeating import');
    await app.button('scan').fire('click');app.source.value='rankmath';app.source.fire('change');assert.equal(app.button('apply').disabled,true,'Source change invalidates dry run');
    const failed=mount(()=>({ok:false,json:async()=>({success:false,data:{message:'Denied'}})}));await failed.button('scan').fire('click');assert.match(failed.status.textContent,/Denied/);assert.equal(failed.button('apply').disabled,true);
    const stuck=mount(()=>result({done:false,cursor:0,counts:{},details:[]}));await stuck.button('scan').fire('click');assert.match(stuck.status.textContent,/cursor did not advance/);assert.equal(stuck.requests.length,1);
    let release;const stopped=mount(()=>new Promise(resolve=>{release=()=>resolve(result({done:true,cursor:0,counts:{ready:1},details:[]}));}));const pending=stopped.button('scan').fire('click');stopped.button('stop').fire('click');release();await pending;assert.equal(stopped.requests.length,1);assert.match(stopped.status.textContent,/Stopped/);assert.equal(stopped.button('apply').disabled,true);
    console.log('PASS: Migration browser batch cursors, confirmation, dry run, source changes, stopping, report state and error handling.');
})().catch(error=>{console.error(error);process.exitCode=1;});
