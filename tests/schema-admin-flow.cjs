// Lightweight DOM smoke of actual mapping editor, no npm/browser dependencies.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const { webcrypto } = require('node:crypto');
const script = fs.readFileSync(path.join(__dirname,'../assets/schema-admin.js'),'utf8');
class Element {
    constructor(tag) { this.tag=tag; this.children=[]; this.dataset={}; this.events={}; this.value=''; this.textContent=''; this.className=''; }
    append(...nodes) {this.children.push(...nodes);}
    replaceChildren(...nodes) {this.children=nodes;}
    addEventListener(name,callback){this.events[name]=callback;}
    dispatchEvent(event){this.events[event.type]?.(event);}
    querySelector(sel){return this.children.find(n=>sel==='.xseo-schema-state'?n.className==='xseo-schema-state':sel==='.xseo-schema-ui'?n.className==='xseo-schema-ui':n.tag==='input');}
    fire(type,value){if(value!==undefined)this.value=value;this.dispatchEvent({type});}
}
const field=(key,type='text',children=[])=>({key,label:key,type,children,google:'recommended'});
const schemas={
    organization:{label:'Organization',fields:[field('name'),field('sameAs','url_list')]},
    faq_page:{label:'FAQPage',fields:[{...field('mainEntity','object_list',[field('name'),field('acceptedAnswer','object',[field('text')])]),loopable:true}]},
    tourist_trip:{label:'TouristTrip',fields:[field('name'),{...field('provider','object',[field('name')]),schema:'organization'}]},
    tourist_attraction:{label:'TouristAttraction',fields:[field('name')]},
};
const org={id:'org-00001',name:'Organization',schema:'organization',enabled:true,scope:'global',target:'',fields:[]};
const common={schemas,types:{tour:'Tours'},taxonomies:{destination:'Destinations'},sources:['static','post_field','acf_field','acf_repeater','acf_sub_field','loop_index','site_option','seo'],sourceFields:{post_field:['post_title'],site_option:['blogname'],seo:['title']},transforms:['none','text','url']};
function mount(state){
    const root=new Element('div'), hidden=new Element('input'), config=new Element('script'), ui=new Element('div');
    config.className='xseo-schema-state';config.textContent=JSON.stringify({...common,...state});ui.className='xseo-schema-ui';root.append(hidden,config,ui);hidden.value=JSON.stringify(state.mode==='local'?state.local:state.mappings);
    const document={createElement:tag=>new Element(tag),querySelectorAll:()=>[root],readyState:'complete',documentElement:new Element('html')};
    vm.runInNewContext(script,{document,window:{crypto:webcrypto},MutationObserver:class{observe(){}},Event:class{constructor(type){this.type=type;}}});
    const flat=node=>[node,...node.children.flatMap(flat)];
    return {ui,hidden,all:()=>flat(ui),json:()=>JSON.parse(hidden.value)};
}
const click=(app,label,n=0)=>{const b=app.all().filter(node=>node.tag==='button'&&node.textContent===label)[n];assert(b,label);b.fire('click');};
const control=(app,label,n=0)=>{const l=app.all().filter(node=>node.tag==='label'&&node.children[0]?.textContent===label)[n];assert(l,label);return l.children[1];};
const app=mount({mode:'central',mappings:{'org-00001':org},local:{},central:{}});
click(app,'Map field'); // PHP empty fields array must become associative object.
control(app,'Value').fire('input','Visit Meteora');
assert.equal(app.json()['org-00001'].fields.name.source.value,'Visit Meteora');
click(app,'Map field');control(app,'Values').fire('input','https://example.test/a\nhttps://example.test/b');
assert.deepEqual(app.json()['org-00001'].fields.sameAs.source.value,['https://example.test/a','https://example.test/b']);
// Change scope and target; multiple mappings independent.
control(app,'Applies to').fire('change','post_type');assert.equal(app.json()['org-00001'].target,'tour');
const picker=app.all().filter(n=>n.tag==='select').at(-1);picker.value='faq_page';click(app,'Add schema');
let faqId=Object.keys(app.json()).find(key=>key!=='org-00001');assert.equal(app.json()[faqId].schema,'faq_page');
click(app,'Map field'); // mainEntity
control(app,'List').fire('change','items');click(app,'Add item');
click(app,'Map field');control(app,'Value',1).fire('input','Question?'); // second value: org name, then FAQ name
click(app,'Map field'); // acceptedAnswer
click(app,'Map field'); // nested text
control(app,'Value',2).fire('input','Answer.');
assert.equal(app.json()[faqId].fields.mainEntity.items[0].acceptedAnswer.children.text.source.value,'Answer.');
click(app,'Remove schema',1);assert.equal(Object.keys(app.json()).length,1);
const local=mount({mode:'local',mappings:{'org-00001':org},local:{},central:{'org-00001':org}});
control(local,'For this content').fire('change','disable');assert.deepEqual(local.json()['org-00001'],{action:'disable'});
control(local,'For this content').fire('change','replace');click(local,'Map field');control(local,'Value').fire('input','Local organization');
assert.equal(local.json()['org-00001'].mapping.fields.name.source.value,'Local organization');
control(local,'For this content').fire('change','inherit');assert.deepEqual(local.json(),{});
local.all().filter(n=>n.tag==='select').at(-1).value='tourist_trip';click(local,'Add schema');const added=Object.values(local.json())[0];assert.equal(added.action,'add');
click(local,'Map field');control(local,'Value').fire('input','A trip');
click(local,'Map field');control(local,'Object').fire('change','reference');control(local,'Mapping').fire('change','org-00001');assert.equal(Object.values(local.json())[0].mapping.fields.provider.reference,'org-00001');
click(local,'Remove schema');assert.deepEqual(local.json(),{});
console.log('PASS: Schema mapping editor add/remove, associative fields, list items, scopes, inheritance, replacement and references.');
