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
  const sourceLabels = {static:'Static value', post_field:'Post field', post_meta:'Post meta', acf_field:'ACF field', acf_option_field:'ACF options page field', acf_repeater:'ACF repeater', acf_sub_field:'ACF repeater subfield', taxonomy:'Taxonomy', author_field:'Author field', site_option:'Site option', term_field:'Term field', seo:'SEO metadata', loop_index:'List position'};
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
  // Match the date/time formats already accepted by the schema engine. Convert
  // for display only: opening a property must never rewrite a saved mapping.
  function dateParts(value) {
    const raw = String(value ?? '').trim();
    const iso = raw.replace(/^(\d{4})(\d{2})(\d{2})$/, '$1-$2-$3');
    const parts = /^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2})(?::(\d{2}))?(Z|[+-]\d{2}:?\d{2})?)?$/.exec(iso);
    if (!parts) return null;
    const [, year, month, day, hour, minute, second, offset] = parts;
    const y = Number(year), m = Number(month), d = Number(day);
    const leap = y % 4 === 0 && (y % 100 !== 0 || y % 400 === 0);
    if (y < 1 || m < 1 || m > 12 || d < 1 || d > [31,leap ? 29 : 28,31,30,31,30,31,31,30,31,30,31][m-1]) return null;
    if (hour !== undefined && (+hour > 23 || +minute > 59 || (second !== undefined && +second > 59))) return null;
    return {date:year+'-'+month+'-'+day, time:hour === undefined ? '' : hour+':'+minute+(second === undefined ? '' : ':'+second), offset:offset || ''};
  }
  function timeValue(value) {
    const raw = String(value ?? '').toLowerCase().replace(/\s+/g, '');
    const military = /^(\d{1,2}):(\d{2})(?::(\d{2}))?$/.exec(raw);
    if (military && +military[1] < 24 && +military[2] < 60 && (!military[3] || +military[3] < 60)) {
      return military[1].padStart(2, '0')+':'+military[2]+(military[3] ? ':'+military[3] : '');
    }
    const meridiem = /^(\d{1,2}):(\d{2})(am|pm)$/.exec(raw);
    if (meridiem && +meridiem[1] >= 1 && +meridiem[1] <= 12 && +meridiem[2] < 60) {
      return String(+meridiem[1] % 12 + (meridiem[3] === 'pm' ? 12 : 0)).padStart(2, '0')+':'+meridiem[2];
    }
    return '';
  }
  function staticDateEditor(field, source, change) {
    const wrap = el('div', undefined, 'xseo-schema-temporal');
    const withTime = field.type === 'datetime', timeOnly = field.type === 'time';
    const saved = source.value;
    const parts = timeOnly ? null : dateParts(saved);
    const date = timeOnly ? null : el('input');
    const time = (withTime || timeOnly) ? el('input') : null;
    const offset = withTime ? el('input') : null;
    if (date) { date.type = 'date'; date.value = parts?.date || ''; }
    if (time) { time.type = 'time'; time.step = '1'; time.value = timeOnly ? timeValue(saved) : parts?.time || ''; }
    if (offset) { offset.type = 'text'; offset.value = parts?.offset || ''; offset.placeholder = 'Site timezone'; offset.disabled = !time.value; }
    const controls = el('div', undefined, 'xseo-schema-temporal-controls');
    if (date) controls.append(labelled(withTime ? 'Date' : 'Value', date));
    if (time) controls.append(labelled(withTime ? 'Time (optional)' : 'Value', time));
    if (offset) controls.append(labelled('UTC offset (optional)', offset));
    wrap.append(controls);
    const legacy = el('p', '', 'description');
    const valid = timeOnly ? Boolean(time.value) : Boolean(date.value);
    legacy.hidden = valid || saved === '' || saved === null || saved === undefined;
    if (!legacy.hidden) legacy.textContent = 'Saved value cannot be displayed in the picker: '+String(saved)+'. It is preserved until you select a new value or clear it.';
    wrap.append(legacy);
    function update() {
      if (offset) offset.disabled = !time.value;
      source.value = timeOnly ? time.value : date.value;
      if (withTime && date.value && time.value) source.value += 'T'+time.value+offset.value.trim();
      legacy.hidden = true;
      change(source);
    }
    [date,time,offset].filter(Boolean).forEach(node => node.addEventListener('input', update));
    wrap.append(button('Clear value', () => {
      if (date) date.value = '';
      if (time) time.value = '';
      if (offset) offset.value = '';
      update();
    }));
    if (withTime) wrap.append(el('p','Leave time empty for a date-only value. With a time, leave the UTC offset empty to use the WordPress site timezone, or enter an offset such as +02:00 or Z.','description'));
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
    let invalidatePreview = () => {};
    const save = () => { summaries.forEach(update => update()); hidden.value = JSON.stringify(local ? overrides : mappings); hidden.dispatchEvent(new Event('change', {bubbles:true})); invalidatePreview(); };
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
      return {'':'Choose a mapping', ...Object.fromEntries(Object.entries(all).filter(([key,v]) => key !== current && (!field.schema || (field.referenceSchemas ? field.referenceSchemas.includes(v.schema) : v.schema===field.schema))).map(([key,v]) => [key, v.name + ' (' + (schemaOptions[v.schema] || v.schema) + ')']))};
    }
    function sourceEditor(source, field, change, loopOnly = false) {
      const wrap = el('div', undefined, 'xseo-schema-sources');
      const available = loopOnly ? ['acf_repeater','acf_field','acf_sub_field','post_meta'] : state.sources.filter(s => s !== 'acf_repeater');
      const type = source.type || available[0];
      wrap.append(labelled('Source', select(choices(available), type, next => change({type:next, ...(next==='static' ? {value:''} : {field:(state.sourceFields[next]||[])[0]||''})}, true))));
      if (type === 'static') {
        if (Object.keys(field.choices || {}).length && field.type === 'text_list') {
          const current = (Array.isArray(source.value) ? source.value : [source.value]).map(v => enumSelection(field, v));
          const group = el('div', undefined, 'xseo-schema-enum-list');
          Object.entries(field.choices).forEach(([key, name]) => {
            const checkbox = el('input'); checkbox.type = 'checkbox'; checkbox.checked = current.includes(key);
            checkbox.addEventListener('change', () => {
              const values = (Array.isArray(source.value) ? source.value : [source.value]).filter(Boolean).map(v => enumSelection(field, v));
              source.value = checkbox.checked ? [...new Set([...values, key])] : values.filter(v => v !== key); change(source);
            });
            const item = el('label'); item.append(checkbox, el('span',name)); group.append(item);
          });
          wrap.append(group);
        } else if (Object.keys(field.choices || {}).length) {
          wrap.append(labelled('Value', select({'':'Choose a value', ...field.choices}, enumSelection(field, source.value), value => { source.value = value; change(source); })));
        } else if (['date','datetime','time'].includes(field.type)) {
          wrap.append(staticDateEditor(field, source, change));
        } else {
          const array = ['image_list','url_list','text_list'].includes(field.type);
          const image = ['image','image_list'].includes(field.type);
          const node = el('textarea'); node.rows = array ? 3 : 2;
          node.placeholder = array ? (image ? 'One URL or attachment ID per line' : field.type === 'text_list' ? 'One value per line' : 'One URL per line') : 'Static value';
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
    function googleMapEditor(source, field, change) {
      const wrap = el('div', undefined, 'xseo-schema-sources');
      const available = ['acf_field','acf_sub_field','acf_option_field'];
      wrap.append(labelled('Source', select(choices(available), source.type, type => change({type,field:''}, true))));
      wrap.append(labelled('Field', input(source.field, value => {source.field=value;change(source);}, source.type === 'acf_sub_field' ? 'ACF Google Map subfield name' : 'ACF Google Map field name or key')));
      if (source.type === 'acf_sub_field') wrap.append(el('p','Uses the selected field in the current repeater row.','description'));
      if (source.type === 'acf_option_field') wrap.append(el('p','Uses the default ACF options page storage.','description'));
      wrap.append(el('p', field.schema === 'geo_coordinates'
        ? 'Reads latitude and longitude from this field. Address mappings are independent.'
        : 'Reads the available street, city, region, postal code and country. Coordinate mappings are independent.', 'description'));
      return wrap;
    }
    function objectConfig(mode, field) {
      if (mode === 'acf_google_map') return {mode,source:{type:'acf_field',field:''}};
      if (mode === 'object') return {mode,children:{},...(!field.children.length?{schema:'tourist_attraction' in schemas ? 'tourist_attraction' : Object.keys(schemaOptions)[0]}:{})};
      if (mode === 'foreach') return {mode,source:{type:'acf_repeater',field:''},children:{}};
      if (mode === 'items') return {mode,items:[]};
      return {mode,reference:''};
    }
    function initial(field) {
      if (field.type==='object') return field.children.length ? {mode:'object',children:{}} : {mode:'object',schema:'tourist_attraction' in schemas ? 'tourist_attraction' : Object.keys(schemas)[0],children:{}};
      if (field.type==='object_list' && field.allowSingle) return {mode:'object',children:{}};
      if (field.type==='object_list') return {mode:'foreach',source:{type:'acf_repeater',field:''},children:{}};
      return {mode:'value',source:{type:'static',value:['image_list','url_list','text_list'].includes(field.type)?[]:''},transform:'none'};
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
      if (existing.mode === 'acf_google_map') { const [source,value] = sourceSummary(existing.source); return ['ACF Google Map', value + ' · ' + source]; }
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
          if (field.type === 'object' || (field.allowSingle && ['object','reference','acf_google_map'].includes(existing.mode))) {
            const nestedType=schemaType(field.schema);
            panel.append(labelled('Object', select({object:'Nested schema object'+(nestedType?' ('+nestedType+')':''),reference:'Reference another mapping',...(field.objectAdapters||{}),...(field.allowSingle ? {foreach:'Generate from repeater / list',items:'Manual items'} : {})}, existing.mode, mode => {config[field.key]=objectConfig(mode,field);refresh();})));
            if (existing.mode==='reference') panel.append(labelled('Mapping',select(referenceChoices(field,current),existing.reference||'',v=>{existing.reference=v;save();})));
            else if (existing.mode==='acf_google_map') panel.append(googleMapEditor(existing.source,field,change));
            else {
              if (!field.children.length) panel.append(labelled('Nested schema',select(schemaOptions,existing.schema,v=>{existing.schema=v;existing.children={};refresh();})));
              const children=field.children.length?field.children:(schemas[existing.schema]?.fields||[]);
              panel.append(el('h4',(nestedType||schemaOptions[existing.schema]||'Nested object')+' properties','xseo-schema-subheading'),tree(children,existing.children,current,depth+1));
            }
          } else if (field.type === 'object_list') {
            panel.append(labelled('List',select({foreach:'Generate from repeater / list',items:'Manual items',...(field.allowSingle?{object:'Single nested object',reference:'Reference another mapping',...(field.objectAdapters||{})}:{})},existing.mode,mode=>{config[field.key]=objectConfig(mode,field);refresh();})));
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
    // Separate panel: all controls are unnamed and all actions are type=button.
    // The current mapping is sent from memory, never through the save form.
    function previewPanel() {
      const panel = el('section', undefined, 'xseo-schema-preview');
      const mapping = Object.values(mappings)[0];
      const initialKind = {taxonomy:'term',homepage:'homepage',posts_index:'index',post_type_archive:'archive'}[mapping.scope] || 'post';
      const kind = select({post:'Post / page / custom post',term:'Taxonomy term',homepage:'Homepage',index:'Posts index',archive:'Post type archive'}, initialKind, resetSample);
      const typeWrap = el('div');
      const searchWrap = el('div', undefined, 'xseo-schema-preview-search');
      // Search and selection are one combobox. Its selected ID is kept separately
      // from the editable label and never enters the mapping's save payload.
      const query = el('input'); query.type='text'; query.placeholder='Search by title, name or ID';
      query.autocomplete='off'; query.maxLength=200; query.setAttribute('role','combobox');
      query.setAttribute('aria-autocomplete','list'); query.setAttribute('aria-expanded','false');
      const suggestions=el('div',undefined,'xseo-schema-sample-options'); suggestions.id=id(); suggestions.hidden=true;
      suggestions.setAttribute('role','listbox'); suggestions.setAttribute('aria-label','Matching public content'); query.setAttribute('aria-controls',suggestions.id);
      const picker=el('div',undefined,'xseo-schema-sample-picker');
      const sampleStatus=el('div','','description'); sampleStatus.setAttribute('role','status');
      let selectedId='', selectedLabel='', choices=[], highlighted=-1, searchTimer=null, opened=false;
      const clearSample=button('Clear selection',()=>{resetResults();query.focus();});
      clearSample.disabled=true;
      picker.append(labelled('Sample content',query),suggestions,clearSample,sampleStatus);
      const status = el('p', '', 'description'); status.setAttribute('role','status');
      const diagnostics = el('div',undefined,'xseo-schema-preview-diagnostics');
      const code = el('textarea',undefined,'xseo-schema-preview-code'); code.readOnly=true; code.rows=14; code.spellcheck=false; code.setAttribute('aria-label','JSON-LD preview');
      const view = select({single:'Selected mapping',graph:'Complete graph'},'single', showResult);
      let result=null, generation=0, searchGeneration=0, currentType='';
      const copy = button('Copy JSON-LD', async () => {
        if (!code.value) return;
        try {
          if (!window.navigator?.clipboard) throw new Error('Clipboard unavailable');
          await window.navigator.clipboard.writeText(code.value);
          status.textContent='JSON-LD copied.';
        } catch (_) { code.focus(); code.select(); status.textContent='JSON-LD selected. Use your browser copy command.'; }
      });
      const generate = button('Generate Preview', generatePreview, 'button button-secondary');
      const actions = el('div',undefined,'xseo-schema-row'); actions.append(generate,copy);
      const options = el('div',undefined,'xseo-schema-preview-options');
      options.append(labelled('Sample type',kind),typeWrap);
      searchWrap.append(picker);
      panel.append(el('h2','JSON-LD preview'),el('p','Uses saved public content and the current unsaved mapping. Saved local overrides and other active mappings still apply. Nothing is saved. Preview is for the first page only. Use the complete graph to validate references.','description'),options,searchWrap,labelled('Output',view),actions,status,diagnostics,code);
      query.addEventListener('focus',()=>{if(!selectedId){scheduleSearch(0);}});
      query.addEventListener('input',()=>{
        selectedId='';selectedLabel='';clearSample.disabled=true;clearResult('Sample changed. Generate a new preview.');scheduleSearch(250);
      });
      query.addEventListener('blur',()=>closeSuggestions());
      query.addEventListener('keydown',event=>{
        if(event.key==='Escape'){event.preventDefault();closeSuggestions();return;}
        if(event.key==='ArrowDown'||event.key==='ArrowUp'){
          event.preventDefault();if(!opened){scheduleSearch(0);return;} if(!choices.length)return;
          highlighted=event.key==='ArrowDown'?(highlighted+1)%choices.length:(highlighted<=0?choices.length-1:highlighted-1);updateHighlight();return;
        }
        if(event.key==='Enter'){event.preventDefault();if(opened&&highlighted>=0&&choices[highlighted])chooseSample(choices[highlighted]);else if(!selectedId)scheduleSearch(0);}
      });
      function clearResult(message='') {
        generation++; result=null; code.value=''; copy.disabled=true; diagnostics.replaceChildren(); status.textContent=message;
      }
      function closeSuggestions() {
        searchGeneration++; if(searchTimer!==null){window.clearTimeout(searchTimer);searchTimer=null;}
        opened=false;choices=[];highlighted=-1;suggestions.hidden=true;suggestions.replaceChildren();
        query.setAttribute('aria-expanded','false');query.removeAttribute('aria-activedescendant');
        sampleStatus.textContent='';
      }
      function resetResults() {
        closeSuggestions();selectedId='';selectedLabel='';query.value='';clearSample.disabled=true;clearResult('');
      }
      function chooseSample(sample) {
        selectedId=String(sample.id);selectedLabel=String(sample.label);query.value=selectedLabel;clearSample.disabled=false;
        closeSuggestions();clearResult('Sample selected. Generate a preview.');
      }
      function updateHighlight(){
        Array.from(suggestions.children).forEach((option,i)=>{option.setAttribute('aria-selected',String(i===highlighted));});
        if(highlighted>=0&&suggestions.children[highlighted]){const option=suggestions.children[highlighted];query.setAttribute('aria-activedescendant',option.id);option.scrollIntoView?.({block:'nearest'});}
        else query.removeAttribute('aria-activedescendant');
      }
      function scheduleSearch(delay){
        closeSuggestions();if(!['post','term'].includes(kind.value))return;
        opened=true;query.setAttribute('aria-expanded','true');suggestions.hidden=false;
        const token=++searchGeneration;sampleStatus.textContent='Searching public content...';
        searchTimer=window.setTimeout(()=>{searchTimer=null;findSamples(token);},delay);
      }
      function resetSample() {
        const choicesForKind=kind.value==='term'?state.taxonomies:kind.value==='archive'?state.archiveTypes||{}:state.types;
        const expected=kind.value==='term'&&mapping.scope==='taxonomy'||kind.value==='post'&&mapping.scope==='post_type'||kind.value==='archive'&&mapping.scope==='post_type_archive';
        currentType=expected&&Object.hasOwn(choicesForKind,mapping.target)?mapping.target:kind.value==='archive'?Object.keys(choicesForKind)[0]||'':'';
        typeWrap.replaceChildren();
        if (['post','term','archive'].includes(kind.value)) {
          const optionsForType=kind.value==='archive'?{'':'Choose an archive',...choicesForKind}:{'':'All types',...choicesForKind};
          typeWrap.append(labelled('Content type',select(optionsForType,currentType,v=>{currentType=v;resetResults();})));
        }
        searchWrap.hidden=!['post','term'].includes(kind.value);
        resetResults();
      }
      function parameters(task) {
        return {action:'xseo_schema_preview',nonce:state.preview.nonce,task,kind:kind.value,type:currentType};
      }
      async function request(fields) {
        const response=await window.fetch(state.preview.url,{method:'POST',credentials:'same-origin',cache:'no-store',body:new URLSearchParams(fields)});
        const payload=await response.json();
        if(!response.ok||!payload.success) throw new Error(payload.data?.message||'Preview request failed. Reload the editor and try again.');
        return payload.data;
      }
      async function findSamples(token) {
        if(token!==searchGeneration||!opened)return;
        try {
          const data=await request({...parameters('search'),query:query.value});
          if(token!==searchGeneration||!opened)return;
          choices=Array.isArray(data.samples)?data.samples:[];highlighted=-1;
          suggestions.replaceChildren();
          choices.forEach((sample,i)=>{
            const option=el('div',String(sample.label),'xseo-schema-sample-option');option.id=suggestions.id+'-'+i;
            option.setAttribute('role','option');option.setAttribute('aria-selected','false');
            // Prevent the textbox from blurring before a pointer selection is committed.
            option.addEventListener('mousedown',event=>event.preventDefault());option.addEventListener('click',()=>chooseSample(sample));suggestions.append(option);
          });
          if(!choices.length){opened=false;suggestions.hidden=true;query.setAttribute('aria-expanded','false');}
          sampleStatus.textContent=choices.length?'Choose a result ('+choices.length+' found).':'No public content found. Try a different search.';
        }catch(error){if(token===searchGeneration){opened=false;suggestions.hidden=true;query.setAttribute('aria-expanded','false');sampleStatus.textContent=error.message||'Sample search failed.';}}
      }
      function showResult() {
        if(!result)return;
        const node=result.graph['@graph'].find(item=>item['@id']===result.selected);
        const output=view.value==='graph'?result.graph:node?{'@context':result.graph['@context'],...node}:null;
        code.value=output?JSON.stringify(output,null,2):'';
        copy.disabled=!code.value;
      }
      async function generatePreview() {
        if(['post','term'].includes(kind.value)&&(!selectedId||query.value!==selectedLabel)){status.textContent='Select a sample first.';return;}
        if(kind.value==='archive'&&!currentType){status.textContent='Select an archive first.';return;}
        clearResult('Generating preview…');const token=++generation;
        const payload=JSON.stringify(mappings);
        try {
          const data=await request({...parameters('generate'),sample:selectedId,revision:state.preview.revision,operation:state.preview.operation,mapping:state.preview.mapping,payload});
          if(token!==generation)return;
          result=data; showResult();
          status.textContent=data.selected?'Selected mapping emitted.':'Selected mapping did not emit a node. See details below.';
          if(data.notes?.length) for(const note of data.notes)diagnostics.append(el('p',note,'description'));
          for(const entry of data.status){
            const item=el('div',undefined,'xseo-schema-preview-result');
            item.append(el('strong',entry.name+' — '+(entry.emitted?'Emitted':'Not emitted')));
            if(entry.messages.length){const list=el('ul');for(const message of entry.messages)list.append(el('li',message));item.append(list);}
            diagnostics.append(item);
          }
        } catch(error){if(token===generation)status.textContent=error.message||'Preview failed.';}
      }
      invalidatePreview=()=>clearResult('Mapping changed. Generate a new preview.');
      resetSample();
      return panel;
    }
    const preview = single && state.preview ? previewPanel() : null;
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
      if (preview) ui.append(preview);
    }
    render();
  }
  function scan() { document.querySelectorAll('.xseo-schema-editor').forEach(init); }
  if(document.readyState==='loading') document.addEventListener('DOMContentLoaded',scan); else scan();
  // Gutenberg can insert its legacy metabox DOM after the initial document is ready.
  const observer = new MutationObserver(records=>{if(records.some(r=>Array.from(r.addedNodes).some(n=>n.nodeType===1&&(n.matches?.('.xseo-schema-editor')||n.querySelector?.('.xseo-schema-editor')))))scan();});
  observer.observe(document.documentElement,{childList:true,subtree:true});
})();
