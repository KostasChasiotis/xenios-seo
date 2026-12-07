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
    removeAttribute(name){delete this.attributes[name];}
    focus(){this.fire('focus');}
    append(...nodes) {this.children.push(...nodes);}
    replaceChildren(...nodes) {this.children=nodes;}
    addEventListener(name,callback){this.events[name]=callback;}
    dispatchEvent(event){this.events[event.type]?.(event);}
    querySelector(sel){return this.children.find(n=>sel==='.xseo-schema-state'?n.className==='xseo-schema-state':sel==='.xseo-schema-ui'?n.className==='xseo-schema-ui':n.tag==='input');}
    fire(type,value){if(value!==undefined)this.value=value;this.dispatchEvent({type,preventDefault(){}});}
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
function mount(state, media, browser={}){
    const root=new Element('div'), hidden=new Element('input'), config=new Element('script'), ui=new Element('div');
    config.className='xseo-schema-state';config.textContent=JSON.stringify({...common,...state});ui.className='xseo-schema-ui';root.append(hidden,config,ui);hidden.value=JSON.stringify(state.mode==='local'?state.local:state.mappings);
    const document={createElement:tag=>new Element(tag),querySelectorAll:()=>[root],readyState:'complete',documentElement:new Element('html')};
    vm.runInNewContext(script,{document,window:{crypto:webcrypto,setTimeout,clearTimeout,wp:media?{media}:undefined,...browser},URLSearchParams,MutationObserver:class{observe(){}},Event:class{constructor(type){this.type=type;}}});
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

// Product uses the shared nested editor for AggregateRating (blueprint-shaped fixture).
const ratingChildren=['ratingValue','ratingCount','reviewCount','bestRating','worstRating'].map(key=>field(key,key.endsWith('Count')?'integer':'number'));
const ratingProduct={...org,id:'rated-product',schema:'product',name:'Rated product',fields:{}};
const ratingApp=mount({mode:'single',schemas:{product:{label:'Product',fields:[field('name'),{...field('aggregateRating','object',ratingChildren),schema:'aggregate_rating'}]}},mappings:{[ratingProduct.id]:ratingProduct},central:{},local:{}});
const mapRatingField=key=>{const node=ratingApp.all().find(n=>n.tag==='button'&&n.attributes['aria-label']==='Map '+key);assert(node,key);node.fire('click');};
mapRatingField('aggregateRating');
assert.equal(control(ratingApp,'Object').value,'object');
mapRatingField('ratingValue');control(ratingApp,'Value').fire('input','4.8');
mapRatingField('reviewCount');control(ratingApp,'Source',1).fire('change','acf_field');control(ratingApp,'Field').fire('input','tour_review_count');
assert.deepEqual(ratingApp.json()[ratingProduct.id].fields.aggregateRating,{mode:'object',children:{ratingValue:staticField('4.8'),reviewCount:{mode:'value',source:{type:'acf_field',field:'tour_review_count'},transform:'none'}}});
console.log('PASS: Product AggregateRating nested mapping supports static rating and dynamic ACF review count.');
// v1.2 enum-list selections, mixed authors, legacy object and reference modes.
const days = {...field('dayOfWeek','text_list'), choices:{'https://schema.org/Monday':'Monday','https://schema.org/Tuesday':'Tuesday','https://schema.org/Sunday':'Sunday'}};
const dayBlueprint={...field('openingHoursSpecification','object_list',[days,field('opens','time'),field('closes','time')]),allowSingle:true,loopable:true,schema:'opening_hours_specification',referenceSchemas:[]};
const authors={...field('author','object_list',[field('name'),{...field('@type'),choices:{Person:'Person',Organization:'Organization'}},field('url','url')]),allowSingle:true,loopable:true,schema:'author',referenceSchemas:['person','organization','travel_agency']};
const newSchemas={...schemas,local_business:{label:'LocalBusiness',fields:[dayBlueprint]},article:{label:'Article',fields:[authors]},blog_posting:{label:'BlogPosting',fields:[authors]},person:{label:'Person',fields:[field('name')]},travel_agency:{label:'TravelAgency',fields:[field('name')]}};
const b={id:'business-001',name:'Business',schema:'local_business',scope:'global',target:'',enabled:true,fields:{}};
const bus=mount({schemas:newSchemas,mode:'single',mappings:{[b.id]:b},central:{},local:{}});
click(bus,'Map field');assert.equal(bus.json()[b.id].fields.openingHoursSpecification.mode,'object');
click(bus,'Map field');
const dayChoice=(app,label)=>app.all().find(n=>n.tag==='label'&&n.children[1]?.textContent===label)?.children[0];
for(const label of ['Monday','Sunday']) {const cb=dayChoice(bus,label);assert(cb);cb.checked=true;cb.fire('change');}
assert.deepEqual(bus.json()[b.id].fields.openingHoursSpecification.children.dayOfWeek.source.value,['https://schema.org/Monday','https://schema.org/Sunday']);
let cb=dayChoice(bus,'Monday');cb.checked=false;cb.fire('change');assert.deepEqual(bus.json()[b.id].fields.openingHoursSpecification.children.dayOfWeek.source.value,['https://schema.org/Sunday']);
control(bus,'Source').fire('change','acf_field');control(bus,'Field').fire('input','business_days');assert.equal(bus.json()[b.id].fields.openingHoursSpecification.children.dayOfWeek.source.field,'business_days');
control(bus,'Object').fire('change','items');click(bus,'Add item');assert.equal(bus.json()[b.id].fields.openingHoursSpecification.items.length,1);
const legacyBlog={id:'legacy-blog',name:'Old blog',schema:'blog_posting',scope:'global',target:'',enabled:true,fields:{author:{mode:'object',children:{name:{mode:'value',source:{type:'static',value:'Existing author'},transform:'none'}}}}};
const articleApp=mount({schemas:newSchemas,mode:'single',mappings:{[legacyBlog.id]:legacyBlog},central:{[org.id]:org,'agency-001':{id:'agency-001',schema:'travel_agency',name:'Agency'}},local:{}});
assert.deepEqual(articleApp.json()[legacyBlog.id],legacyBlog,'Existing object author mapping loads unchanged');
disclosure(articleApp,'author').fire('click');disclosure(articleApp,'name').fire('click');control(articleApp,'Value').fire('input','Edited author');
assert.equal(articleApp.json()[legacyBlog.id].fields.author.children.name.source.value,'Edited author');
control(articleApp,'Object').fire('change','reference');control(articleApp,'Mapping').fire('change','agency-001');assert.equal(articleApp.json()[legacyBlog.id].fields.author.reference,'agency-001');
control(articleApp,'Object').fire('change','items');click(articleApp,'Add item');click(articleApp,'Map field');control(articleApp,'Value').fire('input','First author');click(articleApp,'Map field');control(articleApp,'Value',1).fire('change','Organization');
assert.equal(articleApp.json()[legacyBlog.id].fields.author.items[0]['@type'].source.value,'Organization');
click(articleApp,'Add item');assert.equal(articleApp.json()[legacyBlog.id].fields.author.items.length,2);
console.log('PASS: Multi-day enum mapping, dynamic day source, single/list mode, legacy authors, subtype references and mixed authors.');

// Native temporal controls are selected by blueprint type, including nested/local fields.
const temporalFields=[field('foundingDate','date'),field('datePublished','datetime'),field('dateModified','datetime'),field('badDate','date'),{...field('openingHoursSpecification','object',[field('validFrom','date'),field('opens','time')]),schema:'opening_hours_specification'}];
const temporalSchemas={...schemas,organization:{label:'Organization',fields:temporalFields}};
const dated={...org,fields:{foundingDate:staticField('20200229'),datePublished:staticField('2026-11-10 08:30:45+02:00'),dateModified:staticField('2026-11-11'),badDate:staticField('2026-02-31'),openingHoursSpecification:{mode:'object',children:{validFrom:staticField('2026-12-01'),opens:staticField('6:30 pm')}}}};
const temporalState={mode:'single',schemas:temporalSchemas,mappings:{[org.id]:dated},central:{},local:{}};
const datedApp=mount(temporalState);
assert.deepEqual(datedApp.json()[org.id],dated,'Rendering preserves legacy temporal representations exactly');
for (const key of ['foundingDate','datePublished','dateModified','badDate','openingHoursSpecification','validFrom','opens']) disclosure(datedApp,key).fire('click');
const dates=()=>datedApp.all().filter(n=>n.tag==='input'&&n.type==='date');
const times=()=>datedApp.all().filter(n=>n.tag==='input'&&n.type==='time');
assert.deepEqual(dates().map(n=>n.value),['2020-02-29','2026-11-10','2026-11-11','','2026-12-01']);
assert.deepEqual(times().map(n=>n.value),['08:30:45','','18:30']);
assert.equal(control(datedApp,'UTC offset (optional)').value,'+02:00');
assert.equal(control(datedApp,'UTC offset (optional)',1).disabled,true);
assert(datedApp.all().some(n=>!n.hidden&&n.textContent.includes('Saved value cannot be displayed in the picker: 2026-02-31')));
assert.deepEqual(datedApp.json()[org.id],dated,'Expanding dates does not save or normalize them');
dates()[0].fire('input','2024-02-29');assert.equal(datedApp.json()[org.id].fields.foundingDate.source.value,'2024-02-29');
assert.equal(propertyRows(datedApp)[0].children[2].textContent,'2024-02-29');
dates()[1].fire('input','2026-11-12');assert.equal(datedApp.json()[org.id].fields.datePublished.source.value,'2026-11-12T08:30:45+02:00');
times()[0].fire('input','09:15:00');assert.equal(datedApp.json()[org.id].fields.datePublished.source.value,'2026-11-12T09:15:00+02:00');
control(datedApp,'UTC offset (optional)').fire('input','Z');assert.equal(datedApp.json()[org.id].fields.datePublished.source.value,'2026-11-12T09:15:00Z');
times()[0].fire('input','');assert.equal(datedApp.json()[org.id].fields.datePublished.source.value,'2026-11-12');
assert.equal(control(datedApp,'UTC offset (optional)').disabled,true);
times()[1].fire('input','07:30');assert.equal(datedApp.json()[org.id].fields.dateModified.source.value,'2026-11-11T07:30');
assert.equal(control(datedApp,'UTC offset (optional)',1).disabled,false);
click(datedApp,'Clear value',3);assert.equal(datedApp.json()[org.id].fields.badDate.source.value,'');
dates()[4].fire('input','2026-12-02');times()[2].fire('input','00:30');
assert.equal(datedApp.json()[org.id].fields.openingHoursSpecification.children.validFrom.source.value,'2026-12-02');
assert.equal(datedApp.json()[org.id].fields.openingHoursSpecification.children.opens.source.value,'00:30');
control(datedApp,'Source',0).fire('change','acf_field');control(datedApp,'Field').fire('input','business_founded');
assert.deepEqual(datedApp.json()[org.id].fields.foundingDate.source,{type:'acf_field',field:'business_founded'});
assert.equal(dates().length,4,'Dynamic date source uses the ordinary field selector');
control(datedApp,'Source',0).fire('change','static');assert.equal(dates()[0].value,'');
assert.equal(dates()[0].type,'date');
const localDates=mount({...temporalState,mode:'local',central:{[org.id]:dated}});
control(localDates,'For this content').fire('change','replace');disclosure(localDates,'foundingDate').fire('click');
control(localDates,'Value').fire('input','2001-01-01');assert.equal(localDates.json()[org.id].mapping.fields.foundingDate.source.value,'2001-01-01');
assert(localDates.all().filter(n=>n.textContent==='Clear value'&&n.tag==='button').every(n=>n.type==='button'));
console.log('PASS: Native date/time pickers, legacy value preservation, date-only and explicit offsets, clearing, nested and local fields, and unchanged dynamic sources.');

// Preview requests are explicitly initiated and never submit the mapping form.
// Typed object adapters keep their source choices independent of one another.
const mapMode={acf_google_map:'ACF Google Map field'};
const addressField={...field('address','object',[field('streetAddress'),field('addressLocality')]),schema:'postal_address',objectAdapters:mapMode};
const geoField={...field('geo','object',[field('latitude','number'),field('longitude','number')]),schema:'geo_coordinates',objectAdapters:mapMode};
const mapSchemas={...schemas,tourist_attraction:{label:'TouristAttraction',fields:[addressField,geoField]},organization:{label:'Organization',fields:[{...addressField,type:'object_list',allowSingle:true,loopable:true}]}};
const mapMapping={...trip,schema:'tourist_attraction',fields:{}};
const maps=mount({mode:'single',mappings:{[mapMapping.id]:mapMapping},central:{},local:{},schemas:mapSchemas});
click(maps,'Map field');control(maps,'Object').fire('change','acf_google_map');control(maps,'Field').fire('input','office_address');
click(maps,'Map field');control(maps,'Object',1).fire('change','acf_google_map');control(maps,'Field',1).fire('input','meeting_point');
const mapPayload=()=>maps.json()[mapMapping.id].fields;
assert.deepEqual(mapPayload(),{address:{mode:'acf_google_map',source:{type:'acf_field',field:'office_address'}},geo:{mode:'acf_google_map',source:{type:'acf_field',field:'meeting_point'}}});
assert.equal(propertyRows(maps)[0].children[1].textContent,'ACF Google Map');
assert.match(propertyRows(maps)[1].children[2].textContent,/meeting_point/);
assert.equal(maps.all().filter(n=>n.tag==='button'&&n.textContent==='Map field').length,0,'Object adapter replaces child field controls');
control(maps,'Source',1).fire('change','acf_sub_field');control(maps,'Field',1).fire('input','pickup_coordinates');
assert.equal(mapPayload().address.source.field,'office_address');assert.equal(mapPayload().geo.source.type,'acf_sub_field');
control(maps,'Source').fire('change','acf_option_field');control(maps,'Field').fire('input','business_location');
assert.deepEqual(mapPayload().geo,{mode:'acf_google_map',source:{type:'acf_sub_field',field:'pickup_coordinates'}});
const savedMap={...mapMapping,fields:mapPayload()};
const reopenedMaps=mount({mode:'single',mappings:{[savedMap.id]:savedMap},central:{},local:{},schemas:mapSchemas});
assert.deepEqual(reopenedMaps.json()[savedMap.id],savedMap,'Reloading adapter mappings preserves their payload');
control(reopenedMaps,'Object').fire('change','object');
assert.deepEqual(reopenedMaps.json()[savedMap.id].fields.address,{mode:'object',children:{}});
assert.deepEqual(reopenedMaps.json()[savedMap.id].fields.geo,savedMap.fields.geo,'Switching address to manual mode leaves geo alone');
const listMap=mount({mode:'single',mappings:{[org.id]:org},central:{},local:{},schemas:mapSchemas});
click(listMap,'Map field');control(listMap,'Object').fire('change','items');
control(listMap,'List').fire('change','acf_google_map');control(listMap,'Field').fire('input','location');
assert.deepEqual(listMap.json()[org.id].fields.address,{mode:'acf_google_map',source:{type:'acf_field',field:'location'}},'Organization list can map one complete address');
const localMaps=mount({mode:'local',mappings:{[savedMap.id]:savedMap},central:{[savedMap.id]:savedMap},local:{},schemas:mapSchemas});
control(localMaps,'For this content').fire('change','replace');control(localMaps,'Field',1).fire('input','local_pickup');
assert.equal(localMaps.json()[savedMap.id].mapping.fields.geo.source.field,'local_pickup');
assert.deepEqual(localMaps.json()[savedMap.id].mapping.fields.address,savedMap.fields.address);
console.log('PASS: Independent address and geo object adapters, source switching, single-address list mode, saved payload and local overrides.');
async function previewChecks() {
    const requests=[];const copied=[];
    const graph={'@context':'https://schema.org','@graph':[
        {'@type':'Organization','@id':'https://example.test/#xseo-org-00001','name':'Unsaved example'},
        {'@type':'TouristTrip','@id':'https://example.test/trip/#xseo-trip-00001','provider':{'@id':'https://example.test/#xseo-org-00001'}}
    ]};
    let delayed;
    const preview=mount({mode:'single',mappings:{[org.id]:org},central:{[org.id]:org},local:{},preview:{url:'/wp-admin/admin-ajax.php',nonce:'nonce',revision:'revision',operation:'edit',mapping:org.id}},undefined,{
        navigator:{clipboard:{writeText:async value=>copied.push(value)}},
        fetch:async (url,options)=>{
            const params=Object.fromEntries(options.body);requests.push({url,options,params});
            if(params.task==='search')return {ok:true,json:async()=>({success:true,data:{samples:[{id:11,label:'Public tour #11'}]}})};
            if(params.sample==='11'&&requests.length===3)await new Promise(resolve=>delayed=resolve);
            return {ok:true,json:async()=>({success:true,data:{graph,selected:graph['@graph'][0]['@id'],status:[{name:'Organization',emitted:true,messages:['Optional property omitted.']}],notes:[]}})};
        }
    });
    const tick=()=>new Promise(resolve=>setImmediate(resolve));
    assert.equal(requests.length,0,'Preview does not send a request on render');
    click(preview,'Map field');control(preview,'Value').fire('input','Unsaved example');
    assert.equal(requests.length,0,'Editing does not automatically preview');
    const before=preview.hidden.value;
    const sample=control(preview,'Sample content');
    assert.equal(sample.attributes.role,'combobox');
    sample.fire('input','To');sample.fire('input','Tour');
    await new Promise(resolve=>setTimeout(resolve,300));await tick();
    assert.equal(requests.length,1,'Rapid search input debounced');
    assert.equal(requests[0].params.query,'Tour');assert.equal(requests[0].params.task,'search');
    const options=preview.all().filter(n=>n.attributes.role==='option');assert.equal(options.length,1);
    assert.equal(sample.attributes['aria-expanded'],'true');
    sample.dispatchEvent({type:'keydown',key:'ArrowDown',preventDefault(){}});
    assert.equal(options[0].attributes['aria-selected'],'true');
    sample.dispatchEvent({type:'keydown',key:'Enter',preventDefault(){}});
    assert.equal(sample.value,'Public tour #11');assert.equal(sample.attributes['aria-expanded'],'false');
    click(preview,'Generate Preview');await tick();
    assert.equal(requests[1].params.action,'xseo_schema_preview');assert.equal(requests[1].params.nonce,'nonce');assert.equal(requests[1].params.sample,'11');
    assert.equal(requests[1].options.method,'POST');assert.equal(requests[1].options.cache,'no-store');
    assert.equal(JSON.parse(requests[1].params.payload)[org.id].fields.name.source.value,'Unsaved example');
    const code=preview.all().find(n=>n.className==='xseo-schema-preview-code');
    assert.equal(JSON.parse(code.value)['@type'],'Organization');
    assert.equal(preview.hidden.value,before,'Preview never changes mapping save payload');
    control(preview,'Output').fire('change','graph');assert.deepEqual(JSON.parse(code.value),graph);
    assert.equal(requests.length,2,'Switching output uses existing result');
    click(preview,'Copy JSON-LD');await tick();assert.deepEqual(JSON.parse(copied[0]),graph);
    click(preview,'Generate Preview');await tick();assert(delayed);
    control(preview,'Value').fire('input','Changed after request');delayed();await tick();
    assert.equal(code.value,'','Late response cannot restore stale output after edits');
    assert.equal(requests.length,3,'No request on further mapping edits');
    click(preview,'Clear selection');assert.equal(sample.value,'');
    click(preview,'Generate Preview');await tick();assert.equal(requests.filter(r=>r.params.task!=='search').length,2,'Unselected text cannot generate a preview (focus may trigger a search)');
    sample.fire('input','Tour again');await new Promise(resolve=>setTimeout(resolve,300));await tick();
    preview.all().find(n=>n.attributes.role==='option').fire('click');assert.equal(sample.value,'Public tour #11','Pointer selection');
    control(preview,'Sample type').fire('change','term');assert.equal(sample.value,'','Changing sample kind clears selection');
    assert(preview.all().filter(n=>n.tag==='button'&&['Clear selection','Generate Preview','Copy JSON-LD'].includes(n.textContent)).every(n=>n.type==='button'),'Preview actions cannot submit save form');
    assert.equal(preview.all().filter(n=>n.textContent==='Find samples').length,0,'No separate Find samples button');
    console.log('PASS: Explicit stateless preview search and generation, unsaved payload, graph switch, copy, stale-response handling and no form submission.');
}
previewChecks().catch(error=>{console.error(error);process.exitCode=1;});
