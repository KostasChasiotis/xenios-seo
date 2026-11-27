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
  const sourceLabels = {static:'Static value', post_field:'Post field', post_meta:'Post meta', acf_field:'ACF field', acf_repeater:'ACF repeater', acf_sub_field:'ACF repeater subfield', taxonomy:'Taxonomy', author_field:'Author field', site_option:'Site option', term_field:'Term field', seo:'SEO metadata', loop_index:'List position'};
  const fieldLabels = {ID:'ID',post_title:'Post title',post_content:'Post content',post_excerpt:'Post excerpt',post_name:'Post slug',post_date:'Published date',post_modified:'Modified date',permalink:'Permalink',featured_image:'Featured image',blogname:'Site name',blogdescription:'Site tagline',home:'Homepage URL',siteurl:'WordPress URL',site_icon:'Site icon',custom_logo:'Site logo',display_name:'Display name',user_url:'Website URL',url:'URL',name:'Name',description:'Description',slug:'Slug',title:'Title',image:'Image'};
  const humanize = key => String(key || '').replaceAll('_', ' ').replace(/^./, letter => letter.toUpperCase());
  const choices = arr => Object.fromEntries(arr.map(key => [key, sourceLabels[key] || fieldLabels[key] || humanize(key)]));
  const countLabel = (n, singular, plural = singular + 's') => n + ' ' + (n === 1 ? singular : plural);
  const schemaType = slug => slug ? slug.split('_').map(word => word[0].toUpperCase() + word.slice(1)).join('') : '';
  // Display valid legacy enum values as the matching option, without rewriting saved data.
  function enumSelection(field, value) {
    const raw = String(value ?? '');
    const normalized = raw.trim().replace(/^http:\/\/schema\.org\//, 'https://schema.org/');
    return Object.keys(field.choices || {}).find(key => key === normalized || key.split('/').at(-1).toLowerCase() === normalized.toLowerCase()) || raw;
  }
  function staticImageEditor(node, source, multiple, change) {
    const wrap = el('div', undefined, 'xseo-schema-media');
    wrap.append(labelled(multiple ? 'Values' : 'Value', node));
    const media = window.wp?.media;
    if (typeof media === 'function') {
      let frame;
      const picker = button(multiple ? 'Add images' : 'Select image', () => {
        if (!frame) {
          frame = media({title:multiple ? 'Select images' : 'Select image', library:{type:'image'}, button:{text:multiple ? 'Add images' : 'Use image'}, multiple});
          frame.on('open', () => frame.state().get('selection').reset());
          frame.on('select', () => {
            const ids = frame.state().get('selection').toJSON().filter(item => item.type === 'image' && /^[1-9]\d*$/.test(String(item.id))).map(item => String(item.id));
            if (!ids.length) return;
            if (multiple) {
              const current = Array.isArray(source.value) ? source.value.map(String) : String(source.value ?? '').split(/\r?\n/).map(v=>v.trim()).filter(Boolean);
              source.value = [...new Set([...current, ...ids])];
              node.value = source.value.join('\n');
            } else {
              source.value = ids[0];
              node.value = source.value;
            }
            change(source);
          });
        }
        frame.open();
      });
      wrap.append(picker);
    }
    wrap.append(el('p', multiple ? 'Select images from the Media Library, or enter URLs or attachment IDs, one per line.' : 'Select an image from the Media Library, or enter an image URL or attachment ID.', 'description'));
    return wrap;
  }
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
    // UI-only state is scoped to each field-map object, not saved in the JSON.
    // Manual list items retain their own state even when earlier items are removed.
    const propertyStates = new WeakMap();
    let summaries = [];
    let disclosureId = 0;
    function propertyState(config, key) {
      if (!propertyStates.has(config)) propertyStates.set(config, new Map());
      const states = propertyStates.get(config);
      if (!states.has(key)) states.set(key, {open:false, advanced:false});
      return states.get(key);
    }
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
    const save = () => { summaries.forEach(update => update()); hidden.value = JSON.stringify(local ? overrides : mappings); hidden.dispatchEvent(new Event('change', {bubbles:true})); };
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
        if (Object.keys(field.choices || {}).length) {
          wrap.append(labelled('Value', select({'':'Choose a value', ...field.choices}, enumSelection(field, source.value), value => { source.value = value; change(source); })));
        } else {
          const array = ['image_list','url_list'].includes(field.type);
          const image = ['image','image_list'].includes(field.type);
          const node = el('textarea'); node.rows = array ? 3 : 2;
          node.placeholder = array ? (image ? 'One URL or attachment ID per line' : 'One URL per line') : 'Static value';
          node.value = array ? (Array.isArray(source.value) ? source.value.join('\n') : (source.value || '')) : (source.value ?? '');
          node.addEventListener('input', () => { source.value = array ? node.value.split(/\r?\n/).map(s=>s.trim()).filter(Boolean) : node.value; change(source); });
          wrap.append(image ? staticImageEditor(node, source, array, change) : labelled(array ? 'Values' : 'Value', node));
        }
      } else if (type !== 'loop_index') {
        const options = state.sourceFields[type];
        const control = options ? select(choices(options), source.field || options[0], value => {source.field=value; change(source);}) : input(source.field, value => {source.field=value; change(source);}, type.includes('acf') ? 'ACF field name or key' : 'Field name');
        wrap.append(labelled('Field', control));
        if (!source.field && options) { source.field=options[0]; }
        if (type==='post_meta') wrap.append(el('p','Post meta must be allowlisted by the developer.','description'));
      }
      return wrap;
    }
    function initial(field) {
      if (field.type==='object') return field.children.length ? {mode:'object',children:{}} : {mode:'object',schema:'tourist_attraction' in schemas ? 'tourist_attraction' : Object.keys(schemas)[0],children:{}};
      if (field.type==='object_list') return {mode:'foreach',source:{type:'acf_repeater',field:''},children:{}};
      return {mode:'value',source:{type:'static',value:['image_list','url_list'].includes(field.type)?[]:''},transform:'none'};
    }
    function sourceSummary(source = {}) {
      const type = source.type || '';
      let value;
      if (type === 'static') {
        value = Array.isArray(source.value) ? (source.value.length ? countLabel(source.value.length, 'value') : '') : String(source.value ?? '');
      } else if (type === 'loop_index') value = 'Current row';
      else value = state.sourceFields[type] ? (fieldLabels[source.field] || source.field) : source.field;
      if (source.path) value = (value || '') + ' → ' + source.path;
      return [sourceLabels[type] || humanize(type) || 'Choose source', value || 'Not set'];
    }
    function fieldSummary(field, existing, current) {
      if (!existing) return ['Not mapped', '—'];
      if (existing.mode === 'reference') return ['Mapping reference', referenceChoices(field,current)[existing.reference] || existing.reference || 'Not set'];
      if (existing.mode === 'object') return ['Nested object', (schemaOptions[existing.schema] || schemaType(field.schema) || schemaType(existing.schema) || 'Object') + ' · ' + countLabel(Object.keys(existing.children || {}).length, 'mapped field')];
      if (existing.mode === 'items') return ['Manual list', countLabel(existing.items.length, 'item')];
      const result = sourceSummary(existing.source);
      if (existing.source?.type === 'static' && Object.keys(field.choices || {}).length) {
        const chosen = enumSelection(field, existing.source.value);
        if (Object.prototype.hasOwnProperty.call(field.choices, chosen)) result[1] = field.choices[chosen];
      }
      if (existing.mode === 'foreach') result[1] += ' · ' + countLabel(Object.keys(existing.children || {}).length, 'mapped field');
      if (existing.transform && existing.transform !== 'none') result[1] += ' · ' + humanize(existing.transform);
      return result;
    }
    function advanced(source, existing, change, view, scalar = true) {
      const hasPath = source.type !== 'static' && source.type !== 'loop_index';
      if (!hasPath && !scalar) return null;
      const details = el('details', undefined, 'xseo-schema-advanced');
      // Keep populated advanced settings visible in the row summary, not in an oversized form.
      details.open = view.advanced;
      details.addEventListener('toggle', () => {view.advanced=details.open;});
      details.append(el('summary','Advanced settings'));
      const body=el('div',undefined,'xseo-schema-sources');
      if (hasPath) body.append(labelled('Array path (optional)',input(source.path,value=>{source.path=value;change(source);},'e.g. address.city')));
      if (scalar) body.append(labelled('Transform',select(choices(state.transforms),existing.transform||'none',value=>{existing.transform=value;save();})));
      details.append(body);
      return details;
    }
    function tree(fields, config, current, depth=0, context=null) {
      const wrap = el('div',undefined,'xseo-schema-tree');
      if (depth>12) return wrap;
      if (context) {
        const note = el('p',undefined,'xseo-schema-context');
        const update=()=>{const [source,value]=sourceSummary(context.source);note.textContent='Repeater / list context: '+source+' — '+value+'. Repeater subfields use the current row.';};
        summaries.push(update); update(); wrap.append(note);
      }
      const table=el('table',undefined,'xseo-schema-properties');
      const thead=el('thead'), headings=el('tr'), tbody=el('tbody');
      ['Property','Source','Value','Actions'].forEach(label=>{const th=el('th',label);th.scope='col';headings.append(th);});
      thead.append(headings);table.append(thead,tbody);wrap.append(table);
      fields.forEach(field => {
        const existing = config[field.key];
        const view=propertyState(config,field.key);
        const row=el('tr',undefined,'xseo-schema-property'+(existing?' is-mapped':' is-unmapped'));
        const property=el('td',undefined,'xseo-schema-property-name');
        const name=el('span',undefined,'xseo-schema-property-label');
        name.append(el('strong',field.label),el('span',field.key,'xseo-schema-key'));
        const source=el('td',undefined,'xseo-schema-property-source');
        const value=el('td',undefined,'xseo-schema-property-value');
        const actions=el('td',undefined,'xseo-schema-property-actions');
        source.dataset.label='Source';value.dataset.label='Value';
        const updateSummary=()=>{const summary=fieldSummary(field,existing,current);source.textContent=summary[0];value.textContent=summary[1];value.title=summary[1];};
        summaries.push(updateSummary);updateSummary();
        const google=field.google==='required'?'Google: required (where applicable)':'Google: '+field.google;
        let panelRow, toggle;
        if(existing){
          panelRow=el('tr',undefined,'xseo-schema-property-panel');
          const cell=el('td');cell.colSpan=4;
          const panel=el('div',undefined,'xseo-schema-property-body');
          cell.append(panel);panelRow.append(cell);
          // Toggle in place so editing a row never collapses siblings or loses focus.
          const setOpen=()=>{panelRow.hidden=!view.open;row.className='xseo-schema-property is-mapped'+(view.open?' is-open':'');toggle.setAttribute('aria-expanded',String(view.open));toggle.setAttribute('aria-label',(view.open?'Collapse ':'Expand ')+field.label);};
          toggle=button(undefined,()=>{view.open=!view.open;setOpen();},'xseo-schema-disclosure');
          toggle.append(el('span',undefined,'xseo-schema-chevron'),name);
          panel.id='xseo-schema-property-'+(++disclosureId)+'-'+current;
          toggle.setAttribute('aria-controls',panel.id);setOpen();property.append(toggle);
          const info=el('div',undefined,'xseo-schema-property-info');
          info.append(el('span',google,'description'));
          if(field.description) info.append(el('p',field.description,'description'));
          panel.append(info);
          const change = (next, redraw=false) => {config[field.key].source=next; if(redraw) refresh(); else save();};
          if (field.type === 'object') {
            const nestedType=schemaType(field.schema);
            panel.append(labelled('Object', select({object:'Nested schema object'+(nestedType?' ('+nestedType+')':''),reference:'Reference another mapping'}, existing.mode, mode => {config[field.key]=mode==='object'?initial(field):{mode,reference:''};refresh();})));
            if (existing.mode==='reference') panel.append(labelled('Mapping',select(referenceChoices(field,current),existing.reference||'',v=>{existing.reference=v;save();})));
            else {
              if (!field.children.length) panel.append(labelled('Nested schema',select(schemaOptions,existing.schema,v=>{existing.schema=v;existing.children={};refresh();})));
              const children=field.children.length?field.children:(schemas[existing.schema]?.fields||[]);
              panel.append(el('h4',(nestedType||schemaOptions[existing.schema]||'Nested object')+' properties','xseo-schema-subheading'),tree(children,existing.children,current,depth+1));
            }
          } else if (field.type === 'object_list') {
            panel.append(labelled('List',select({foreach:'Generate from repeater / list',items:'Manual items'},existing.mode,mode=>{config[field.key]=mode==='foreach'?initial(field):{mode,items:[]};refresh();})));
            if(existing.mode==='foreach') {
              panel.append(sourceEditor(existing.source,field,change,true));
              const extra=advanced(existing.source,existing,change,view,false);if(extra)panel.append(extra);
              panel.append(el('h4',(schemaType(field.schema)||'List item')+' properties','xseo-schema-subheading'),tree(field.children,existing.children,current,depth+1,existing));
            } else {
              existing.items.forEach((item,i)=>{const box=el('div',undefined,'xseo-schema-list-item');const header=el('div',undefined,'xseo-schema-row');header.append(el('strong','Item '+(i+1)),button('Remove item',()=>{existing.items.splice(i,1);refresh();},'button-link-delete'));box.append(header,tree(field.children,item,current,depth+1));panel.append(box);});
              panel.append(button('Add item',()=>{existing.items.push({});refresh();}));
            }
          } else {
            panel.append(sourceEditor(existing.source,field,change));
            const extra=advanced(existing.source,existing,change,view);if(extra)panel.append(extra);
          }
        } else {
          property.append(name);
          if(field.google==='required') property.append(el('span','Required by Google (where applicable)','xseo-schema-required'));
        }
        const action=button(existing?'Remove':'Map field',()=>{if(existing){delete config[field.key];view.open=false;view.advanced=false;}else{config[field.key]=initial(field);view.open=true;}refresh();},existing?'button-link-delete':'button button-small');
        action.setAttribute('aria-label',(existing?'Remove ':'Map ')+field.label);actions.append(action);
        row.append(property,source,value,actions);tbody.append(row);if(panelRow)tbody.append(panelRow);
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
      if (schemas[mapping.schema]) card.append(el('h3','Field mappings','xseo-schema-heading'),el('p','Select a mapped property to edit its source or nested properties. Unmapped properties are not included.','description'),tree(schemas[mapping.schema].fields,mapping.fields,mapping.id));
      else card.append(el('p','Schema is no longer registered. Remove this mapping or restore the schema.'));
      if(!single && !inherited) card.append(button('Remove schema',()=>{delete overrides[mapping.id];refresh();},'button xseo-schema-remove'));
      return card;
    }
    function render() {
      summaries = [];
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
