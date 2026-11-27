// Lightweight DOM smoke of actual mapping editor, no npm/browser dependencies.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const { webcrypto } = require('node:crypto');
const script = fs.readFileSync(path.join(__dirname,'../assets/schema-admin.js'),'utf8');
class Element {
    constructor(tag) { this.tag=tag; this.children=[]; this.dataset={}; this.events={}; this.value=''; this.textContent=''; this.className=''; this.attributes={}; }
    setAttribute(name,value){this.attributes[name]=String(value);}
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
function mount(state, media){
    const root=new Element('div'), hidden=new Element('input'), config=new Element('script'), ui=new Element('div');
    config.className='xseo-schema-state';config.textContent=JSON.stringify({...common,...state});ui.className='xseo-schema-ui';root.append(hidden,config,ui);hidden.value=JSON.stringify(state.mode==='local'?state.local:state.mappings);
    const document={createElement:tag=>new Element(tag),querySelectorAll:()=>[root],readyState:'complete',documentElement:new Element('html')};
    vm.runInNewContext(script,{document,window:{crypto:webcrypto,wp:media?{media}:undefined},MutationObserver:class{observe(){}},Event:class{constructor(type){this.type=type;}}});
    const flat=node=>[node,...node.children.flatMap(flat)];
    return {ui,hidden,all:()=>flat(ui),json:()=>JSON.parse(hidden.value)};
}
const click=(app,label,n=0)=>{const b=app.all().filter(node=>node.tag==='button'&&node.textContent===label)[n];assert(b,label);b.fire('click');};
const control=(app,label,n=0)=>{const l=app.all().filter(node=>node.tag==='label'&&node.children[0]?.textContent===label)[n];assert(l,label);return l.children[1];};
const app=mount({mode:'single',mappings:{'org-00001':org},local:{},central:{'org-00001':org}});
click(app,'Map field'); // PHP empty fields array must become associative object.
control(app,'Value').fire('input','Visit Meteora');
assert.equal(app.json()['org-00001'].fields.name.source.value,'Visit Meteora');
click(app,'Map field');control(app,'Values').fire('input','https://example.test/a\nhttps://example.test/b');
assert.deepEqual(app.json()['org-00001'].fields.sameAs.source.value,['https://example.test/a','https://example.test/b']);
control(app,'Applies to').fire('change','post_type');assert.equal(app.json()['org-00001'].target,'tour');
const faq={id:'faq-00001',name:'FAQ',schema:'faq_page',enabled:true,scope:'global',target:'',fields:{}};
const faqApp=mount({mode:'single',mappings:{[faq.id]:faq},local:{},central:{[org.id]:org}});
click(faqApp,'Map field'); // mainEntity
control(faqApp,'List').fire('change','items');click(faqApp,'Add item');
click(faqApp,'Map field');control(faqApp,'Value').fire('input','Question?');
click(faqApp,'Map field'); // acceptedAnswer
click(faqApp,'Map field'); // nested text
control(faqApp,'Value',1).fire('input','Answer.');
assert.equal(faqApp.json()[faq.id].fields.mainEntity.items[0].acceptedAnswer.children.text.source.value,'Answer.');
const cards = app => app.all().filter(n=>n.tag==='details'&&n.className==='xseo-schema-mapping');
const local=mount({mode:'local',mappings:{'org-00001':org},local:{},central:{'org-00001':org}});
control(local,'For this content').fire('change','disable');assert.deepEqual(local.json()['org-00001'],{action:'disable'});
control(local,'For this content').fire('change','replace');click(local,'Map field');control(local,'Value').fire('input','Local organization');
assert.equal(local.json()['org-00001'].mapping.fields.name.source.value,'Local organization');
control(local,'For this content').fire('change','inherit');assert.deepEqual(local.json(),{});
local.all().filter(n=>n.tag==='select').at(-1).value='tourist_trip';click(local,'Add schema');const added=Object.values(local.json())[0];assert.equal(added.action,'add');
click(local,'Map field');control(local,'Value').fire('input','A trip');
click(local,'Map field');control(local,'Object').fire('change','reference');control(local,'Mapping').fire('change','org-00001');assert.equal(Object.values(local.json())[0].mapping.fields.provider.reference,'org-00001');
cards(local)[0].open=false;
local.all().filter(n=>n.tag==='select').at(-1).value='faq_page';click(local,'Add schema');
assert.equal(cards(local)[0].open,false,'Adding local schema preserves closed state');
assert.equal(cards(local)[1].open,true);
click(local,'Remove schema',1);assert.equal(cards(local)[0].open,false,'Removing local schema preserves closed state');
click(local,'Remove schema');assert.deepEqual(local.json(),{});
// Dedicated central editor submits one mapping but keeps all central references.
const trip={id:'trip-00001',name:'Trip',schema:'tourist_trip',enabled:true,scope:'post_type',target:'tour',fields:{}};
const single=mount({mode:'single',mappings:{[trip.id]:trip},central:{[org.id]:org,[trip.id]:trip},local:{}});
assert.equal(cards(single).length,0,'Single edit screen is not an accordion');
assert.equal(single.all().filter(n=>n.tag==='button'&&['Add schema','Remove schema'].includes(n.textContent)).length,0);
click(single,'Map field');control(single,'Value').fire('input','Visit Meteora trip');
click(single,'Map field');control(single,'Object').fire('change','reference');control(single,'Mapping').fire('change',org.id);
assert.deepEqual(Object.keys(single.json()),[trip.id]);
assert.equal(single.json()[trip.id].fields.provider.reference,org.id);
assert.equal(single.json()[trip.id].fields.name.source.value,'Visit Meteora trip');
// Compact table regression: opening/closing a property is UI-only, with live summaries.
const disclosure=(app,label)=>{const node=app.all().find(n=>n.tag==='button'&&n.className==='xseo-schema-disclosure'&&n.attributes['aria-label']?.endsWith(' '+label));assert(node,label);return node;};
const propertyRows=app=>app.all().filter(n=>n.tag==='tr'&&n.className.startsWith('xseo-schema-property '));
const panels=app=>app.all().filter(n=>n.tag==='tr'&&n.className==='xseo-schema-property-panel');
const mappedFaq={...faq,fields:{mainEntity:{mode:'foreach',source:{type:'acf_repeater',field:'faq'},children:{name:{mode:'value',source:{type:'acf_sub_field',field:'faq_question'},transform:'none'},acceptedAnswer:{mode:'object',children:{text:{mode:'value',source:{type:'acf_sub_field',field:'faq_answer'},transform:'none'}}}}}}};
const compact=mount({mode:'single',mappings:{[faq.id]:mappedFaq},central:{},local:{}});
assert.deepEqual(compact.json()[faq.id],mappedFaq,'Initial render preserves saved data');
assert.equal(panels(compact).every(p=>p.hidden),true,'Mapped rows initially collapsed');
const before=compact.hidden.value;
disclosure(compact,'mainEntity').fire('click');
assert.equal(panels(compact)[0].hidden,false);
assert.equal(disclosure(compact,'mainEntity').attributes['aria-expanded'],'true');
assert.equal(compact.hidden.value,before,'Expanding does not change the payload');
assert.equal(propertyRows(compact)[0].children[1].textContent,'ACF repeater');
assert.match(propertyRows(compact)[0].children[2].textContent,/faq · 2 mapped fields/);
assert.match(compact.all().find(n=>n.className==='xseo-schema-context').textContent,/faq/);
control(compact,'Field').fire('input','new_faq');
assert.match(propertyRows(compact)[0].children[2].textContent,/new_faq/);
assert.match(compact.all().find(n=>n.className==='xseo-schema-context').textContent,/new_faq/);
disclosure(compact,'acceptedAnswer').fire('click');
disclosure(compact,'text').fire('click');
const extra=compact.all().filter(n=>n.className==='xseo-schema-advanced');
assert(extra.every(n=>!n.open),'Advanced options collapsed initially');
extra.at(-1).open=true;extra.at(-1).fire('toggle');
control(compact,'Array path (optional)',2).fire('input','answer.value');
control(compact,'Transform',1).fire('change','text');
assert.match(propertyRows(compact).at(-1).children[2].textContent,/faq_answer → answer.value · Text/);
// Change source on a different row, causing a structural redraw.
control(compact,'Source',1).fire('change','static');
assert.equal(disclosure(compact,'mainEntity').attributes['aria-expanded'],'true');
assert.equal(disclosure(compact,'name').attributes['aria-expanded'],'false');
assert.equal(disclosure(compact,'acceptedAnswer').attributes['aria-expanded'],'true');
assert.equal(disclosure(compact,'text').attributes['aria-expanded'],'true');
assert.equal(compact.all().filter(n=>n.className==='xseo-schema-advanced').at(-1).open,true);
assert.equal(compact.json()[faq.id].fields.mainEntity.children.acceptedAnswer.children.text.source.path,'answer.value');
assert.equal(compact.json()[faq.id].fields.mainEntity.children.name.source.type,'static');
// Removing an earlier manual list item must not move its expansion state onto the survivor.
const manualFaq={...faq,fields:{mainEntity:{mode:'items',items:[{name:{mode:'value',source:{type:'static',value:'First'},transform:'none'}},{name:{mode:'value',source:{type:'static',value:'Second'},transform:'none'}}]}}};
const manual=mount({mode:'single',mappings:{[faq.id]:manualFaq},central:{},local:{}});
const names=()=>manual.all().filter(n=>n.className==='xseo-schema-disclosure'&&n.attributes['aria-label']?.endsWith(' name'));
names()[1].fire('click');click(manual,'Remove item');
assert.equal(names()[0].attributes['aria-expanded'],'true');
assert.equal(manual.json()[faq.id].fields.mainEntity.items[0].name.source.value,'Second');
console.log('PASS: Compact rows, unchanged initial payload, live summaries, repeater context, advanced settings and independent expansion state.');
console.log('PASS: Schema mapping editor add/remove, associative fields, list items, scopes, inheritance, replacement, references, single-mapping editing and accordion state.');

// Media API is supplied by WordPress; the editor does not fetch media on initial render.
const frames=[];
function nativeMedia(options){
    const handlers={};let selected=[];
    const frame={options,opens:0,on:(event,fn)=>{handlers[event]=fn;},state:()=>({get:key=>{assert.equal(key,'selection');return {reset:()=>{selected=[];},toJSON:()=>selected};}}),open:()=>{frame.opens++;handlers.open?.();},choose:items=>{selected=items;handlers.select();}};
    frames.push(frame);return frame;
}
const staticField=value=>({mode:'value',source:{type:'static',value},transform:'none'});
const enumChoices={'https://schema.org/InStock':'In Stock','https://schema.org/Reserved':'Reserved','https://schema.org/MadeToOrder':'Made To Order'};
const pickerSchemas={...schemas,organization:{label:'Organization',fields:[field('logo','image'),field('images','image_list'),{...field('availability','url'),choices:enumChoices},{...field('priceCurrency'),choices:{EUR:'EUR',USD:'USD'}},field('url','url')]}};
const pickOrg={...org,fields:{logo:staticField('https://example.test/old-logo.png'),images:staticField(['https://example.test/manual.jpg','42']),availability:staticField('http://schema.org/InStock'),priceCurrency:staticField('eur'),url:staticField('https://example.test/')}};
const mediaState={mode:'single',schemas:pickerSchemas,mappings:{[org.id]:pickOrg},central:{},local:{}};
const mediaApp=mount(mediaState,nativeMedia);
assert.equal(frames.length,0,'No media modal initialized until user requests it');
assert.deepEqual(mediaApp.json()[org.id],pickOrg,'Existing IDs/URLs and legacy enum values not rewritten on mount');
disclosure(mediaApp,'logo').fire('click');click(mediaApp,'Select image');
assert.equal(frames[0].options.multiple,false);assert.equal(frames[0].options.library.type,'image');
frames[0].choose([{id:12,type:'image'}]);
assert.equal(mediaApp.json()[org.id].fields.logo.source.value,'12');assert.equal(control(mediaApp,'Value').value,'12');
assert.match(propertyRows(mediaApp)[0].children[2].textContent,/12/);
click(mediaApp,'Select image');assert.equal(frames.length,1);assert.equal(frames[0].opens,2);
frames[0].choose([{id:13,type:'application'}]);assert.equal(mediaApp.json()[org.id].fields.logo.source.value,'12','Non-image ignored');
control(mediaApp,'Value').fire('input','https://example.test/manual-logo.jpg');assert.equal(mediaApp.json()[org.id].fields.logo.source.value,'https://example.test/manual-logo.jpg','Manual URL still accepted');
disclosure(mediaApp,'images').fire('click');click(mediaApp,'Add images');assert.equal(frames[1].options.multiple,true);
frames[1].choose([{id:42,type:'image'},{id:43,type:'image'},{id:44,type:'image'}]);
assert.deepEqual(mediaApp.json()[org.id].fields.images.source.value,['https://example.test/manual.jpg','42','43','44']);
assert.equal(control(mediaApp,'Values').value,'https://example.test/manual.jpg\n42\n43\n44');
control(mediaApp,'Values').fire('input','');assert.deepEqual(mediaApp.json()[org.id].fields.images.source.value,[],'Manual clear removes images');
disclosure(mediaApp,'availability').fire('click');
const availability=control(mediaApp,'Value',1);assert.equal(availability.tag,'select');assert.equal(availability.value,'https://schema.org/InStock');
assert.equal(availability.children.length,4,'Blank plus all blueprint options');
assert.equal(mediaApp.json()[org.id].fields.availability.source.value,'http://schema.org/InStock');
assert.equal(propertyRows(mediaApp)[2].children[2].textContent,'In Stock');
availability.fire('change','https://schema.org/Reserved');assert.equal(mediaApp.json()[org.id].fields.availability.source.value,'https://schema.org/Reserved');
assert.equal(propertyRows(mediaApp)[2].children[2].textContent,'Reserved');
assert.equal(control(mediaApp,'Value',2).value,'EUR','Legacy lowercase currency displayed correctly');
control(mediaApp,'Value',2).fire('change','USD');assert.equal(mediaApp.json()[org.id].fields.priceCurrency.source.value,'USD');
control(mediaApp,'Source',2).fire('change','acf_field');control(mediaApp,'Field').fire('input','tour_availability');
assert.deepEqual(mediaApp.json()[org.id].fields.availability.source,{type:'acf_field',field:'tour_availability'});
control(mediaApp,'Source',2).fire('change','static');assert.equal(control(mediaApp,'Value',1).tag,'select');
assert.equal(control(mediaApp,'Value',1).value,'');
control(mediaApp,'Source',0).fire('change','acf_field');control(mediaApp,'Field').fire('input','tour_logo');
assert.deepEqual(mediaApp.json()[org.id].fields.logo.source,{type:'acf_field',field:'tour_logo'});
assert(!mediaApp.all().some(n=>n.tag==='button'&&n.textContent==='Select image'),'Media picker only for static images');
const legacyUnknown={...pickOrg,fields:{availability:staticField('https://example.test/custom')}};
const unknownApp=mount({...mediaState,mappings:{[org.id]:legacyUnknown}},nativeMedia);
assert.match(control(unknownApp,'Value').children.at(-1).textContent,/unavailable/);assert.deepEqual(unknownApp.json()[org.id],legacyUnknown);
const noMedia=mount(mediaState);assert.equal(control(noMedia,'Value').tag,'textarea');assert(!noMedia.all().some(n=>n.textContent==='Select image'));
const mediaLocal=mount({...mediaState,mode:'local',mappings:{[org.id]:pickOrg},central:{[org.id]:pickOrg}},nativeMedia);
control(mediaLocal,'For this content').fire('change','replace');click(mediaLocal,'Select image');frames.at(-1).choose([{id:55,type:'image'}]);
assert.equal(mediaLocal.json()[org.id].mapping.fields.logo.source.value,'55','Local override shares image editor');
console.log('PASS: Static image Media Library single/multiple selection, manual URLs, enum dropdowns, legacy values, dynamic sources and local overrides.');
