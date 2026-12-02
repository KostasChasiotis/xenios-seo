// Dependency-free DOM smoke of the actual native editor, using mocked editor stores.
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const path = require('node:path');
const script = fs.readFileSync(path.join(__dirname, '../assets/admin.js'), 'utf8');
class Node {
    constructor(id = '') { this.id = id; this.dataset = {}; this.attrs = {}; this.events = {}; this.value = ''; this.textContent = ''; this.hidden = false; }
    addEventListener(name, fn) { (this.events[name] ||= []).push(fn); }
    dispatchEvent(event) { (this.events[event.type] || []).forEach(fn => fn({...event, target: this, preventDefault() {}})); }
    fire(type, props = {}) { this.dispatchEvent({type, ...props}); }
    setAttribute(name, value) { this.attrs[name] = String(value); }
    getAttribute(name) { return this.attrs[name] ?? null; }
    removeAttribute(name) { delete this.attrs[name]; }
    hasAttribute(name) { return name in this.attrs; }
    focus() { this.focused = true; }
}
function mount({kind = 'post', block = false, schema = true, image = 'https://example.test/featured.png'} = {}) {
    const root = new Node(), config = new Node(), fields = {}, groups = {}, text = {}, docEvents = {};
    let subscriber, mutationCallback, title = 'First title', featured = 10, media = {}, dispatches = 0, mediaReads = 0;
    const outsideTitle = new Node(kind === 'term' ? 'name' : 'title'); outsideTitle.value = title;
    const thumb = new Node('_thumbnail_id'); thumb.value = '10';
    const classicImage = new Node(); classicImage.setAttribute('src','https://example.test/new-classic.png');
    config.textContent = JSON.stringify({kind, siteName:'Xenios', url:'https://example.test/tour/', description:'Saved fallback description', featuredId:10, image, fallbackImage:'https://example.test/default.png'});
    for (const id of ['xseo_title','xseo_description','xseo_canonical','xseo_noindex','xseo_sitemap_exclude','xseo_use_placeholder','xseo_clear_fields','xseo_title_counter','xseo_desc_counter']) fields['#'+id] = new Node(id);
    fields['#xseo_title'].placeholder = 'First title - Xenios';
    fields['.xseo-content-state'] = config; fields['.xseo-snippet-preview'] = new Node();
    for (const n of ['site','url','domain','title','description','image']) text[n] = [new Node(),new Node()];
    for (const [group, keys] of Object.entries({...(schema ? {editor:['seo','schema']} : {}),preview:['google','meta','twitter']})) {
        const list = new Node(), buttons = keys.map(key => { const n = new Node('xseo-'+group+'-'+key+'-tab'); n.dataset.xseoTab = key; return n; });
        list.dataset.xseoTablist = group; list.querySelectorAll = () => buttons;
        const panels = keys.map(key => fields['[data-xseo-panel="'+group+':'+key+'"]'] = new Node());
        groups[group] = {list,buttons,panels};
    }
    root.querySelector = selector => fields[selector];
    root.querySelectorAll = selector => selector === '[data-xseo-tablist]' ? Object.values(groups).map(g => g.list) : text[selector.replace('.xseo-preview-','')] || [];
    const document = {readyState:'complete',documentElement:new Node(),querySelectorAll:()=>[root],getElementById:id=>id===outsideTitle.id ? outsideTitle : id==='_thumbnail_id' && kind==='post' ? thumb : null,
        querySelector:()=>classicImage,addEventListener:(type,fn)=>docEvents[type]=fn};
    const wp = block ? {data:{select:store=>store==='core/editor'?{getEditedPostAttribute:key=>key==='title'?title:key==='featured_media'?featured:undefined}:{getMedia:id=>{mediaReads++;return media[id];}},subscribe:fn=>subscriber=fn,dispatch:()=>{dispatches++;throw Error('Preview must not dispatch metadata writes');}},htmlEntities:{decodeEntities:s=>s.replace(/&amp;/g,'&')}} : undefined;
    vm.runInNewContext(script,{document,window:{wp},URL,Event:class{constructor(type){this.type=type;}},MutationObserver:class{constructor(cb){mutationCallback=cb;}observe(){}}});
    return {fields,text,groups,field:id=>fields['#'+id],changeTitle(v){title=v;outsideTitle.value=v;if(block)subscriber();else docEvents.input({target:outsideTitle});},changeFeatured(id,url){featured=id;thumb.value=String(id);if(url)media[id]={source_url:url};if(block)subscriber();else{if(url)classicImage.setAttribute('src',url);mutationCallback([{target:{closest:()=>true},addedNodes:[]}]);}},dispatches:()=>dispatches,mediaReads:()=>mediaReads};
}
const app = mount({block:true});
const input = (id,value) => {app.field(id).value=value;app.field(id).fire('input');};
const title = app.field('xseo_title');
assert.equal(title.placeholder,'First title - Xenios');
assert.equal(app.text.title[0].textContent,'First title - Xenios');
assert.equal(app.text.description[0].textContent,'Saved fallback description');
assert.equal(app.text.image[0].getAttribute('src'),'https://example.test/featured.png');
assert.equal(app.mediaReads(),0,'Saved featured image requires no REST resolution');
app.changeTitle('New &amp; revised');assert.equal(title.placeholder,'New & revised - Xenios');
app.field('xseo_use_placeholder').fire('click');assert.equal(title.value,'New & revised - Xenios');
input('xseo_description','Description update');assert.equal(app.text.description[1].textContent,'Description update');
input('xseo_title','😀'.repeat(30));assert.match(app.field('xseo_title_counter').textContent,/30 chars • good/);
input('xseo_title','a'.repeat(301));assert.equal(app.field('xseo_title_counter').className,'xseo-counter xseo-bad');assert.equal(app.text.title[0].textContent.length,300);
input('xseo_title','<b>Title</b>');assert.equal(app.text.title[0].textContent,'Title');
input('xseo_canonical','https://other.test/page/');assert.equal(app.text.domain[0].textContent,'other.test');
input('xseo_canonical','javascript:alert(1)');assert.equal(app.text.url[0].textContent,'https://example.test/tour/');
input('xseo_canonical','https://example.test/#fragment');assert.equal(app.text.url[0].textContent,'https://example.test/tour/');
app.field('xseo_noindex').checked=true;
const {buttons,panels}=app.groups.editor;assert.equal(panels[0].hidden,false);assert.equal(panels[1].hidden,true);
buttons[1].fire('click');assert.equal(panels[1].hidden,false);assert.equal(panels[0].hidden,true);assert.equal(title.value,'<b>Title</b>');
buttons[1].fire('keydown',{key:'Home'});assert.equal(panels[0].hidden,false);assert.equal(buttons[0].attrs['aria-selected'],'true');
app.groups.preview.buttons[2].fire('click');assert.equal(app.groups.preview.panels[2].hidden,false);assert.equal(app.groups.preview.panels[0].hidden,true);
app.changeFeatured(0);assert.equal(app.text.image[0].getAttribute('src'),'https://example.test/default.png');
app.changeFeatured(11,'https://example.test/new.png');assert.equal(app.text.image[1].getAttribute('src'),'https://example.test/new.png');
app.changeFeatured(12,'javascript:alert(1)');assert.equal(app.text.image[0].getAttribute('src'),'https://example.test/default.png');
app.field('xseo_sitemap_exclude').checked=true; app.field('xseo_clear_fields').fire('click'); assert.equal(app.field('xseo_sitemap_exclude').checked,false);assert.equal(title.value,'');assert.equal(app.field('xseo_description').value,'');assert.equal(app.field('xseo_canonical').value,'');assert.equal(app.field('xseo_noindex').checked,false);assert.equal(app.text.title[0].textContent,'New & revised - Xenios');assert.equal(app.dispatches(),0);
const classic=mount();classic.changeTitle('Classic rename');assert.equal(classic.field('xseo_title').placeholder,'Classic rename - Xenios');classic.changeFeatured(11,'https://example.test/new-classic.png');assert.equal(classic.text.image[0].getAttribute('src'),'https://example.test/new-classic.png');classic.changeFeatured(-1);assert.equal(classic.text.image[0].getAttribute('src'),'https://example.test/default.png');
const term=mount({kind:'term',schema:false});term.changeTitle('Renamed term');assert.equal(term.text.title[0].textContent,'Renamed term - Xenios');assert.equal(term.text.image[0].getAttribute('src'),'https://example.test/default.png');assert.equal(term.groups.editor,undefined);
console.log('PASS: Unified editor tabs, live title/description/canonical, counters, media fallbacks, keyboard controls and stateless previews.');
require('./schema-admin-flow.cjs');

require('./migration-flow.cjs');

require('./sitemap-admin-flow.cjs');

require('./redirect-admin-flow.cjs');
