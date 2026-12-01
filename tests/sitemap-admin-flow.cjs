// Exercise the real search-select controller without external dependencies.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
class Node {
    constructor(){this.nodes={};this.events={};this.children=[];this.attrs={};this.dataset={};this.value='';this.textContent='';this.className='';this.classList={contains:c=>this.className.split(' ').includes(c)};}
    querySelector(s){return this.nodes[s]??(this.nodes[s]=new Node());}
    addEventListener(type,fn){this.events[type]=fn;}
    fire(type,event={}){return this.events[type]?.({target:this,preventDefault(){},...event});}
    setAttribute(k,v){this.attrs[k]=v;} removeAttribute(k){delete this.attrs[k];}
    append(...nodes){nodes.forEach(n=>{n.parent=this;this.children.push(n);});}
    replaceChildren(...nodes){this.children=[];this.append(...nodes);}
    remove(){this.parent.children=this.parent.children.filter(n=>n!==this);}
    closest(){return this.parent;}scrollIntoView(){}
}
function mount(){
    const rule=new Node(),individual=new Node(),config={textContent:JSON.stringify({url:'/ajax',nonce:'test',types:{post:'Posts'},taxonomies:{category:'Categories'}})};
    rule.querySelector('.xseo-sitemap-mode').value='all';rule.querySelector('.xseo-sitemap-taxonomy').value='category';individual.querySelector('.xseo-sitemap-kind').value='post';
    const requests=[],pending=[],timers=new Map();let seq=0,excluded=false;
    vm.runInNewContext(fs.readFileSync(path.join(__dirname,'../assets/sitemap-admin.js'),'utf8'),{
        document:{getElementById:id=>id==='xseo-sitemap-config'?config:individual,querySelectorAll:()=>[rule],createElement:()=>new Node(),createTextNode:()=>new Node()},
        Option:class extends Node{constructor(text,value){super();this.textContent=text;this.value=value;}},URLSearchParams,
        setTimeout:fn=>{timers.set(++seq,fn);return seq;},clearTimeout:id=>timers.delete(id),
        fetch:async(url,request)=>{assert.equal(url,'/ajax');assert.equal(request.credentials,'same-origin');const f=Object.fromEntries(request.body);requests.push(f);let data;
            if(f.task==='change'){excluded=f.exclude==='1';data={item:{id:42,label:'Post',excluded}};}
            else if(f.query==='late'){return new Promise(resolve=>pending.push(resolve));}
            else {data={items:f.kind==='term'?[{id:11,label:'Term'},{id:12,label:'Other'}]:[{id:42,label:'Post',excluded}]};}
            return {ok:true,json:async()=>({success:true,data})};}
    });
    return {rule,individual,requests,pending,run:async()=>{const f=[...timers.values()];timers.clear();f.forEach(fn=>fn());await new Promise(resolve=>setImmediate(resolve));}};
}
(async()=>{
    const a=mount(),r=a.rule,p=r.querySelector('.xseo-sitemap-picker'),i=a.individual,ip=i.querySelector('.xseo-sitemap-picker');
    const mode=r.querySelector('.xseo-sitemap-mode');assert.equal(r.querySelector('.xseo-sitemap-rule-terms').hidden,true);mode.value='include';mode.fire('change');assert.equal(r.querySelector('.xseo-sitemap-rule-terms').hidden,false);
    const input=p.querySelector('.xseo-sitemap-search'),results=p.querySelector('.xseo-sitemap-results');input.value='Term';input.fire('input');await a.run();assert.equal(results.children.length,2);input.fire('keydown',{key:'ArrowDown'});input.fire('keydown',{key:'Enter'});assert.equal(r.querySelector('.xseo-sitemap-term-ids').value,'11');
    input.fire('focus');await a.run();results.children[0].fire('click');assert.equal(r.querySelector('.xseo-sitemap-term-ids').value,'11');input.fire('focus');await a.run();results.children[1].fire('click');assert.equal(r.querySelector('.xseo-sitemap-term-ids').value,'11,12');
    const list=r.querySelector('.xseo-sitemap-selected');list.fire('click',{target:list.children[0].children[2]});assert.equal(r.querySelector('.xseo-sitemap-term-ids').value,'12');
    const search=ip.querySelector('.xseo-sitemap-search'),choices=ip.querySelector('.xseo-sitemap-results'),button=i.querySelector('.xseo-sitemap-change');assert.equal(button.disabled,true);
    search.value='late';search.fire('input');await a.run();search.value='Post';search.fire('input');await a.run();a.pending[0]({ok:true,json:async()=>({success:true,data:{items:[{id:99,label:'Stale'}]}})});await new Promise(resolve=>setImmediate(resolve));assert.equal(choices.children[0].textContent,'Post');choices.children[0].fire('click');assert.equal(button.disabled,false);assert.equal(a.requests.filter(x=>x.task==='change').length,0);
    await button.fire('click');assert.equal(button.textContent,'Restore to sitemap');await button.fire('click');assert.equal(button.textContent,'Exclude from sitemap');assert.deepEqual(a.requests.filter(x=>x.task==='change').map(x=>x.exclude),['1','0']);
    i.querySelector('.xseo-sitemap-kind').value='term';i.querySelector('.xseo-sitemap-kind').fire('change');assert.equal(button.disabled,true);assert.equal(i.querySelector('.xseo-sitemap-type').children.length,2);
    console.log('PASS: Sitemap term filters, duplicate prevention, stale search responses, keyboard selection and explicit exclude/restore.');
})().catch(error=>{console.error(error);process.exitCode=1;});
