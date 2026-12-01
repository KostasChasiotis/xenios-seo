(() => {
    'use strict';
    const config = document.getElementById('xseo-sitemap-config');
    if (!config) return;
    const state = JSON.parse(config.textContent);
    const call = async fields => {
        const body = new URLSearchParams({action:'xseo_sitemap_content', nonce:state.nonce, ...fields});
        const response = await fetch(state.url, {method:'POST', credentials:'same-origin', body});
        const data = await response.json();
        if (!response.ok || !data.success) throw new Error(data.data?.message || 'Sitemap request failed.');
        return data.data;
    };
    let nextId = 0;
    // Search results and selected IDs are separate; late responses cannot overwrite selection.
    function picker(root, params, select, invalidate = () => {}) {
        const input = root.querySelector('.xseo-sitemap-search');
        const results = root.querySelector('.xseo-sitemap-results');
        const status = root.querySelector('.xseo-sitemap-status');
        results.id = 'xseo-sitemap-results-' + (++nextId);
        input.setAttribute('aria-controls', results.id);
        let token = 0, timer = null, items = [], active = -1;
        function close() {
            token++; clearTimeout(timer); timer = null;
            items = []; active = -1; results.replaceChildren(); results.hidden = true;
            input.setAttribute('aria-expanded','false'); input.removeAttribute('aria-activedescendant');
        }
        function highlight(index) {
            if (!items.length) return;
            active = (index + items.length) % items.length;
            [...results.children].forEach((node, i) => node.setAttribute('aria-selected', String(i === active)));
            input.setAttribute('aria-activedescendant', results.children[active].id);
            results.children[active].scrollIntoView({block:'nearest'});
        }
        function choose(index) {
            const item = items[index]; if (!item) return;
            close(); input.value = ''; status.textContent = ''; select(item);
        }
        function search() {
            close(); const fields = params();
            if (!fields) { status.textContent = 'No eligible content type.'; return; }
            const current = token;
            status.textContent = 'Searching…';
            timer = setTimeout(async () => {
                try {
                    const data = await call({task:'search', query:input.value, ...fields});
                    if (current !== token) return;
                    items = Array.isArray(data.items) ? data.items : [];
                    items.forEach((item,index) => {
                        const option = document.createElement('div');
                        option.id = results.id + '-' + index; option.setAttribute('role','option'); option.setAttribute('aria-selected','false');
                        option.textContent = item.label + (item.excluded ? ' — excluded' : '');
                        option.addEventListener('pointerdown', e => e.preventDefault());
                        option.addEventListener('click', () => choose(index));
                        results.append(option);
                    });
                    results.hidden = !items.length;
                    input.setAttribute('aria-expanded', String(!!items.length));
                    status.textContent = items.length ? 'Select a result.' : 'No results. Try a different name or ID.';
                } catch (error) { if (current === token) status.textContent = error.message; }
            }, 200);
        }
        input.addEventListener('focus', search);
        input.addEventListener('input', () => { invalidate(); search(); });
        input.addEventListener('blur', () => { close(); status.textContent = ''; });
        input.addEventListener('keydown', e => {
            if (e.key === 'Escape') { e.preventDefault(); close(); status.textContent = ''; }
            else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); if (!items.length) search(); else highlight(active < 0 ? (e.key === 'ArrowDown' ? 0 : items.length-1) : active + (e.key === 'ArrowDown' ? 1 : -1)); }
            else if (e.key === 'Enter') { e.preventDefault(); if (items.length) choose(active < 0 ? 0 : active); }
        });
        return () => {close(); input.value = ''; status.textContent = '';};
    }
    document.querySelectorAll('.xseo-sitemap-rule').forEach(rule => {
        const mode = rule.querySelector('.xseo-sitemap-mode');
        const terms = rule.querySelector('.xseo-sitemap-rule-terms');
        const taxonomy = rule.querySelector('.xseo-sitemap-taxonomy');
        const ids = rule.querySelector('.xseo-sitemap-term-ids');
        const selected = rule.querySelector('.xseo-sitemap-selected');
        const sync = () => { ids.value = [...selected.children].map(node=>node.dataset.id).join(','); };
        const reset = picker(rule.querySelector('.xseo-sitemap-picker'), () => taxonomy.value ? {kind:'term',type:taxonomy.value} : null, item => {
            if ([...selected.children].some(node => node.dataset.id === String(item.id)) || selected.children.length >= 250) return;
            const li = document.createElement('li'); li.dataset.id = String(item.id);
            const span = document.createElement('span'); span.textContent = item.label;
            const remove = document.createElement('button'); remove.type = 'button'; remove.className='button-link-delete xseo-sitemap-remove'; remove.textContent='Remove';
            li.append(span, document.createTextNode(' '), remove); selected.append(li); sync();
        });
        selected.addEventListener('click', event => { if (event.target.classList.contains('xseo-sitemap-remove')) { event.target.closest('li').remove(); sync(); } });
        function modeChanged() { terms.hidden = mode.value === 'all'; reset(); }
        taxonomy.addEventListener('change',reset); mode.addEventListener('change',modeChanged); modeChanged();
    });
    const individual = document.getElementById('xseo-sitemap-individual');
    if (!individual) return;
    const kind = individual.querySelector('.xseo-sitemap-kind'), type = individual.querySelector('.xseo-sitemap-type');
    const only = individual.querySelector('.xseo-sitemap-excluded-only'), choice = individual.querySelector('.xseo-sitemap-choice');
    const button = individual.querySelector('.xseo-sitemap-change'), message = individual.querySelector('.xseo-sitemap-message');
    let selected = null, busy = false;
    function display() { choice.textContent = selected ? selected.label + (selected.excluded ? ' — explicitly excluded' : ' — not explicitly excluded') : ''; button.disabled = busy || !selected; button.textContent = selected?.excluded ? 'Restore to sitemap' : 'Exclude from sitemap'; }
    function invalidate() {selected=null;message.textContent='';display();}
    const reset = picker(individual.querySelector('.xseo-sitemap-picker'), () => ({kind:kind.value,type:type.value,excluded_only:only.checked?'1':'0'}), item => {selected=item;message.textContent='';display();},invalidate);
    function filtersChanged() { reset(); invalidate(); }
    function kindChanged() { type.replaceChildren(new Option('All','')); Object.entries(kind.value==='post'?state.types:state.taxonomies).forEach(([key,label])=>type.append(new Option(label,key))); filtersChanged(); }
    kind.addEventListener('change',kindChanged);type.addEventListener('change',filtersChanged);only.addEventListener('change',filtersChanged);kindChanged();
    button.addEventListener('click',async () => {
        if (!selected || busy) return;
        busy=true;display(); const source=selected, sourceKind=kind.value;
        try {
            const data=await call({task:'change',kind:sourceKind,id:String(source.id),exclude:source.excluded?'0':'1'});
            if (selected === source && kind.value===sourceKind) {selected=data.item;message.textContent='Exclusion setting saved.';}
        } catch (error) { if(selected===source) message.textContent=error.message; }
        finally {busy=false;display();}
    });
})();
