/* Blueprint-driven schema mapping editor. No runtime JS or external dependencies. */
(function () {
  'use strict';
  const clone = value => JSON.parse(JSON.stringify(value));
  const id = () => 'm-' + Array.from(window.crypto.getRandomValues(new Uint8Array(16)), b => b.toString(16).padStart(2, '0')).join('');
  const el = (tag, text, cls) => {
    const node = document.createElement(tag);
    if (text !== undefined) node.textContent = text;
    if (cls) node.className = cls;
    return node;
  };
  function button(text, fn, cls = 'button') {
    const node = el('button', text, cls); node.type = 'button'; node.addEventListener('click', fn); return node;
  }
  function select(options, value, fn) {
    const node = el('select');
    Object.entries(options).forEach(([key, label]) => { const opt = el('option', label); opt.value = key; node.append(opt); });
    if (!(value in options) && value) { const opt = el('option', value + ' (unavailable)'); opt.value = value; node.append(opt); }
    node.value = value; node.addEventListener('change', () => fn(node.value)); return node;
  }
  const sourceLabels = {acf_field:'ACF field', acf_repeater:'ACF repeater', acf_sub_field:'ACF repeater subfield'};
  const choices = arr => Object.fromEntries(arr.map(key => [key, sourceLabels[key] || key.replaceAll('_', ' ')]));
  function input(value, fn, placeholder = '') {
    const node = el('input'); node.type = 'text'; node.value = value || ''; node.placeholder = placeholder;
    node.addEventListener('input', () => fn(node.value)); return node;
  }
  function labelled(label, control) { const row = el('label', undefined, 'xseo-schema-control'); row.append(el('span', label), control); return row; }
  function init(root) {
    if (root.dataset.ready) return;
    const state = JSON.parse(root.querySelector('.xseo-schema-state').textContent);
    const hidden = root.querySelector('input[name="xseo_schema_payload"]');
    const ui = root.querySelector('.xseo-schema-ui');
    root.dataset.ready = '1';
    const local = state.mode === 'local';
    const single = !local;
    const expanded = new Map();
    const cards = new Map();
    const mappings = state.mappings || {};
    const overrides = state.local || {};
    // PHP serializes empty associative arrays as []; convert field maps to objects before editing.
    function normalizeFields(fields) {
      const result = {...fields};
      Object.values(result).forEach(config => {
        if (config.children) config.children = normalizeFields(config.children);
        if (config.items) config.items = config.items.map(normalizeFields);
      });
      return result;
    }
    Object.values(mappings).forEach(mapping => { mapping.fields = normalizeFields(mapping.fields); });
    Object.values(overrides).forEach(entry => { if (entry.mapping) entry.mapping.fields = normalizeFields(entry.mapping.fields); });
    const schemas = state.schemas;
    const save = () => { hidden.value = JSON.stringify(local ? overrides : mappings); hidden.dispatchEvent(new Event('change', {bubbles:true})); };
    const refresh = () => {
      cards.forEach((card, key) => expanded.set(key, card.open));
      cards.clear();
      render(); save();
    };
    const schemaOptions = Object.fromEntries(Object.entries(schemas).map(([key, item]) => [key, item.label]));
    function newMapping(slug) { return {id:id(), name:schemas[slug].label, schema:slug, scope:'global', target:'', enabled:true, fields:{}}; }
    function addControl() {
      const row = el('div', undefined, 'xseo-schema-row');
      const picker = select(schemaOptions, Object.keys(schemaOptions)[0], () => {});
      row.append(picker, button('Add schema', () => { const mapping = newMapping(picker.value); overrides[mapping.id] = {action:'add', mapping}; refresh(); }, 'button button-primary'));
      return row;
    }
    function referenceChoices(field, current) {
      const all = local ? {...state.central, ...Object.fromEntries(Object.entries(overrides).filter(([,v]) => v.action==='add').map(([key,v]) => [key,v.mapping]))} : {...state.central, ...mappings};
      return {'':'Choose a mapping', ...Object.fromEntries(Object.entries(all).filter(([key,v]) => key !== current && (!field.schema || v.schema===field.schema)).map(([key,v]) => [key, v.name + ' (' + (schemaOptions[v.schema] || v.schema) + ')']))};
    }
    function sourceEditor(source, field, change, loopOnly = false) {
      const wrap = el('div', undefined, 'xseo-schema-sources');
      const available = loopOnly ? ['acf_repeater','acf_field','acf_sub_field','post_meta'] : state.sources.filter(s => s !== 'acf_repeater');
      const type = source.type || available[0];
      wrap.append(labelled('Source', select(choices(available), type, next => change({type:next, ...(next==='static' ? {value:''} : {field:(state.sourceFields[next]||[])[0]||''})}, true))));
      if (type === 'static') {
        const array = ['image_list','url_list'].includes(field.type);
        const node = el('textarea'); node.rows = array ? 3 : 2; node.placeholder = array ? 'One URL or attachment ID per line' : 'Static value';
        node.value = array ? (Array.isArray(source.value) ? source.value.join('\n') : (source.value || '')) : (source.value ?? '');
        node.addEventListener('input', () => { source.value = array ? node.value.split(/\r?\n/).map(s=>s.trim()).filter(Boolean) : node.value; change(source); });
        wrap.append(labelled(array ? 'Values' : 'Value', node));
      } else if (type !== 'loop_index') {
        const options = state.sourceFields[type];
        const control = options ? select(choices(options), source.field || options[0], value => {source.field=value; change(source);}) : input(source.field, value => {source.field=value; change(source);}, type.includes('acf') ? 'ACF field name or key' : 'Field name');
        wrap.append(labelled('Field', control));
        if (!source.field && options) { source.field=options[0]; }
        if (type==='post_meta') wrap.append(el('p','Post meta must be allowlisted by the developer.','description'));
      }
      if (type !== 'static' && type !== 'loop_index') wrap.append(labelled('Array path (optional)', input(source.path, value => {source.path=value; change(source);}, 'e.g. address.city')));
      return wrap;
    }
    function initial(field) {
      if (field.type==='object') return field.children.length ? {mode:'object',children:{}} : {mode:'object',schema:'tourist_attraction' in schemas ? 'tourist_attraction' : Object.keys(schemas)[0],children:{}};
      if (field.type==='object_list') return {mode:'foreach',source:{type:'acf_repeater',field:''},children:{}};
      return {mode:'value',source:{type:'static',value:['image_list','url_list'].includes(field.type)?[]:''},transform:'none'};
    }
    function tree(fields, config, current, depth=0) {
      const wrap = el('div',undefined,'xseo-schema-tree');
      if (depth>12) return wrap;
      fields.forEach(field => {
        const existing = config[field.key];
        const section = el('div',undefined,'xseo-schema-field');
        const head = el('div',undefined,'xseo-schema-row');
        const title = el('strong',field.label + ' (' + field.key + ')');
        head.append(title, el('span', field.google === 'required' ? 'Google: required (where applicable)' : 'Google: '+field.google, 'description'), button(existing?'Remove':'Map field', () => { if(existing) delete config[field.key]; else config[field.key]=initial(field); refresh(); }));
        section.append(head);
        if (existing) {
          const change = (value, redraw=false) => {config[field.key].source=value; if(redraw) refresh(); else save();};
          if (field.type === 'object') {
            const modes = {object:'Nested schema object',reference:'Reference another mapping'};
            section.append(labelled('Object', select(modes, existing.mode, mode => { config[field.key] = mode==='object'?initial(field):{mode,reference:''}; refresh(); })));
            if (existing.mode==='reference') section.append(labelled('Mapping',select(referenceChoices(field,current),existing.reference||'',value=>{existing.reference=value;save();})));
            else {
              if (!field.children.length) section.append(labelled('Nested schema',select(schemaOptions,existing.schema,v=>{existing.schema=v;existing.children={};refresh();})));
              const children = field.children.length ? field.children : (schemas[existing.schema]?.fields || []);
              section.append(tree(children,existing.children,current,depth+1));
            }
          } else if (field.type === 'object_list') {
            section.append(labelled('List',select({foreach:'Generate from repeater / list',items:'Manual items'},existing.mode,mode=>{config[field.key]=mode==='foreach'?initial(field):{mode,items:[]};refresh();})));
            if(existing.mode==='foreach') {section.append(sourceEditor(existing.source,field,change,true),tree(field.children,existing.children,current,depth+1));}
            else {existing.items.forEach((item,i)=>{const box=el('div',undefined,'xseo-schema-list-item');box.append(el('strong','Item '+(i+1)),button('Remove item',()=>{existing.items.splice(i,1);refresh();}),tree(field.children,item,current,depth+1));section.append(box);});section.append(button('Add item',()=>{existing.items.push({});refresh();}));}
          } else {
            section.append(sourceEditor(existing.source,field,change),labelled('Transform',select(choices(state.transforms),existing.transform||'none',value=>{existing.transform=value;save();})));
          }
        }
        wrap.append(section);
      });
      return wrap;
    }
    function mappingCard(mapping, inherited=false) {
      const card = el(single ? 'section' : 'details', undefined, 'xseo-schema-mapping');
      if (!single) {
        card.open = expanded.get(mapping.id) ?? true;
        cards.set(mapping.id, card);
      }
      const summary = el(single ? 'h2' : 'summary', mapping.name + ' — ' + (schemaOptions[mapping.schema] || mapping.schema)); card.append(summary);
      if (!inherited) card.append(labelled('Mapping name', input(mapping.name, v=>{mapping.name=v;summary.textContent=v+' — '+(schemaOptions[mapping.schema]||mapping.schema);save();})));
      if (!local) {
        const toggle=el('input');toggle.type='checkbox';toggle.checked=mapping.enabled;toggle.addEventListener('change',()=>{mapping.enabled=toggle.checked;save();});card.append(labelled('Enabled',toggle));
        card.append(labelled('Applies to',select({global:'All supported pages',post_type:'Post type',taxonomy:'Taxonomy archive',posts_index:'Posts index',homepage:'Homepage',post_type_archive:'Post type archive'},mapping.scope,v=>{mapping.scope=v;mapping.target=(v==='post_type'||v==='post_type_archive')?Object.keys(state.types)[0]||'':v==='taxonomy'?Object.keys(state.taxonomies)[0]||'':'';refresh();})));
        if (mapping.scope==='post_type'||mapping.scope==='taxonomy'||mapping.scope==='post_type_archive') card.append(labelled('Target',select(mapping.scope==='taxonomy'?state.taxonomies:state.types,mapping.target,v=>{mapping.target=v;save();})));
      }
      if (schemas[mapping.schema]) card.append(tree(schemas[mapping.schema].fields,mapping.fields,mapping.id));
      else card.append(el('p','Schema is no longer registered. Remove this mapping or restore the schema.'));
      if(!single && !inherited) card.append(button('Remove schema',()=>{delete overrides[mapping.id];refresh();},'button xseo-schema-remove'));
      return card;
    }
    function render() {
      ui.replaceChildren();
      if(local){
        Object.entries(mappings).forEach(([key,mapping])=>{
          const box=el('div',undefined,'xseo-schema-inherited');
          const action=overrides[key]?.action||'inherit';
          box.append(el('strong',mapping.name+' — '+(schemaOptions[mapping.schema]||mapping.schema)),labelled('For this content',select({inherit:'Inherit',disable:'Disable',replace:'Replace fields'},action,v=>{if(v==='inherit')delete overrides[key];else if(v==='disable')overrides[key]={action:v};else {overrides[key]={action:v,mapping:clone(mapping)};expanded.delete(key);}refresh();})));
          if(action==='replace') box.append(mappingCard(overrides[key].mapping,true));
          ui.append(box);
        });
        Object.entries(overrides).forEach(([key,entry])=>{if(entry.action==='add')ui.append(mappingCard(entry.mapping));else if(!mappings[key]){const row=el('div',undefined,'xseo-schema-row');row.append(el('span','Inactive or removed inherited mapping: '+key),button('Remove override',()=>{delete overrides[key];refresh();}));ui.append(row);}});
      } else Object.values(mappings).forEach(mapping=>ui.append(mappingCard(mapping)));
      if (!single) ui.append(addControl());
    }
    render();
  }
  function scan() { document.querySelectorAll('.xseo-schema-editor').forEach(init); }
  if(document.readyState==='loading') document.addEventListener('DOMContentLoaded',scan); else scan();
  // Gutenberg can insert its legacy metabox DOM after the initial document is ready.
  const observer = new MutationObserver(records=>{if(records.some(r=>Array.from(r.addedNodes).some(n=>n.nodeType===1&&(n.matches?.('.xseo-schema-editor')||n.querySelector?.('.xseo-schema-editor')))))scan();});
  observer.observe(document.documentElement,{childList:true,subtree:true});
})();
