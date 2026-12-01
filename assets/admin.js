// Native metabox and term form. Only WordPress's normal form save persists values.
(function () {
    'use strict';
    const mounted = new WeakMap();
    const selector = '.xseo-content-editor';
    const chars = value => Array.from(value);
    const plain = value => String(value || '').replace(/<(script|style)\b[^>]*>[\s\S]*?<\/\1\s*>/gi, '').replace(/<[^>]*>/g, '').replace(/\s+/gu, ' ').trim();
    const clean = (value, max) => chars(plain(value)).slice(0, max).join('');
    function httpUrl(value, canonical = false) {
        if (typeof value !== 'string' || !/^https?:\/\//i.test(value) || /[\x00-\x20\x7f<>"\\]/.test(value)) return '';
        try {
            const url = new URL(value);
            return url.hostname && !url.username && !url.password && (!canonical || !value.includes('#')) ? value : '';
        } catch (_) { return ''; }
    }
    function initTabs(root, list) {
        const group = list.dataset.xseoTablist;
        const buttons = Array.from(list.querySelectorAll('[data-xseo-tab]'));
        const panels = buttons.map(button => root.querySelector('[data-xseo-panel="' + group + ':' + button.dataset.xseoTab + '"]'));
        if (!buttons.length || panels.some(panel => !panel)) return;
        const activate = (index, focus = false) => {
            buttons.forEach((button, i) => {
                button.setAttribute('aria-selected', String(i === index));
                button.tabIndex = i === index ? 0 : -1;
                panels[i].hidden = i !== index;
                panels[i].setAttribute('role', 'tabpanel');
                panels[i].setAttribute('aria-labelledby', button.id);
            });
            if (focus) buttons[index].focus();
        };
        buttons.forEach((button, index) => {
            button.addEventListener('click', () => activate(index));
            button.addEventListener('keydown', event => {
                let next;
                switch (event.key) {
                    case 'ArrowLeft': next = (index + buttons.length - 1) % buttons.length; break;
                    case 'ArrowRight': next = (index + 1) % buttons.length; break;
                    case 'Home': next = 0; break;
                    case 'End': next = buttons.length - 1; break;
                    default: return;
                }
                event.preventDefault(); activate(next, true);
            });
        });
        // A hidden field still participates in form validation. Reveal its panel.
        panels.forEach((panel, index) => panel.addEventListener('invalid', () => activate(index), true));
        activate(0);
        list.hidden = false;
    }
    function counter(node, value, min, goodMax, hardMax) {
        const n = chars(value).length;
        const bad = n > hardMax;
        const good = n >= min && n <= goodMax;
        const label = bad ? 'too long' : n < min ? 'short' : n > goodMax ? 'long' : 'good';
        node.className = 'xseo-counter ' + (bad ? 'xseo-bad' : good ? 'xseo-ok' : 'xseo-warn');
        node.textContent = n + ' chars • ' + label;
    }
    function editorStore() {
        try { return window.wp?.data?.select('core/editor'); } catch (_) { return null; }
    }
    function init(root) {
        if (mounted.has(root)) return;
        const config = root.querySelector('.xseo-content-state');
        const title = root.querySelector('#xseo_title');
        const description = root.querySelector('#xseo_description');
        const canonical = root.querySelector('#xseo_canonical');
        if (!config || !title || !description || !canonical) return;
        let state;
        try { state = JSON.parse(config.textContent); } catch (_) { return; }
        const preview = root.querySelector('.xseo-snippet-preview');
        const text = (name, value) => root.querySelectorAll('.xseo-preview-' + name).forEach(el => {
            if (el.textContent !== value) el.textContent = value;
        });
        let lastEditorTitle, lastFeatured, lastImage;
        function currentTitle() {
            if (state.kind === 'term') return document.getElementById('name')?.value;
            const edited = editorStore()?.getEditedPostAttribute?.('title');
            if (typeof edited === 'string' || typeof edited?.raw === 'string') {
                const value = typeof edited === 'string' ? edited : edited.raw;
                return window.wp?.htmlEntities?.decodeEntities?.(value) ?? value;
            }
            return document.getElementById('title')?.value;
        }
        function currentImage() {
            const fallback = httpUrl(state.fallbackImage);
            if (state.kind !== 'post') return fallback;
            const editor = editorStore();
            const blockId = editor?.getEditedPostAttribute?.('featured_media');
            if (typeof blockId === 'number') {
                if (!blockId) return fallback;
                if (blockId === state.featuredId) return httpUrl(state.image) || fallback;
                // Core's media resolver may make an authenticated, same-site REST read.
                const media = window.wp?.data?.select('core')?.getMedia?.(blockId);
                return httpUrl(media?.source_url) || fallback;
            }
            const thumbnail = document.getElementById('_thumbnail_id');
            if (thumbnail) {
                const id = Number(thumbnail.value);
                if (id <= 0) return fallback;
                if (id === state.featuredId) return httpUrl(state.image) || fallback;
                const src = document.querySelector('#set-post-thumbnail img')?.getAttribute('src');
                return httpUrl(src) || fallback;
            }
            return httpUrl(state.image) || fallback;
        }
        function refresh() {
            const postTitle = currentTitle();
            if (postTitle !== undefined) {
                const placeholder = [plain(postTitle), state.siteName].filter(Boolean).join(' - ');
                if (title.placeholder !== placeholder) title.placeholder = placeholder;
            }
            counter(root.querySelector('#xseo_title_counter'), title.value, 30, 65, 300);
            counter(root.querySelector('#xseo_desc_counter'), description.value, 120, 160, 1000);
            const url = httpUrl(canonical.value.trim(), true) || httpUrl(state.url, true);
            text('site', state.siteName || '');
            text('url', url);
            text('domain', url ? new URL(url).hostname : '');
            text('title', clean(title.value, 300) || title.placeholder || '');
            text('description', clean(description.value, 1000) || state.description || '');
            const image = currentImage();
            root.querySelectorAll('.xseo-preview-image').forEach(el => {
                if (image) {
                    if (el.getAttribute('src') !== image) el.setAttribute('src', image);
                } else if (el.hasAttribute('src')) el.removeAttribute('src');
                el.hidden = !image;
            });
            lastEditorTitle = postTitle;
            lastFeatured = editorStore()?.getEditedPostAttribute?.('featured_media');
            lastImage = image;
        }
        const button = root.querySelector('#xseo_use_placeholder');
        button.addEventListener('click', () => { title.value = title.placeholder || ''; title.dispatchEvent(new Event('input', {bubbles: true})); });
        const clear = root.querySelector('#xseo_clear_fields');
        clear?.addEventListener('click', () => {
            [title, description, canonical].forEach(field => { field.value = ''; field.dispatchEvent(new Event('input', {bubbles: true})); });
            const noindex = root.querySelector('#xseo_noindex');
            noindex.checked = false;
            noindex.dispatchEvent(new Event('change', {bubbles: true}));
            const exclude = root.querySelector('#xseo_sitemap_exclude');
            if (exclude) { exclude.checked = false; exclude.dispatchEvent(new Event('change', {bubbles: true})); }
        });
        [title, description, canonical].forEach(field => field.addEventListener('input', refresh));
        root.querySelectorAll('[data-xseo-tablist]').forEach(list => initTabs(root, list));
        if (preview) preview.hidden = false;
        mounted.set(root, {refresh, storeChanged() {
            const nextTitle = currentTitle();
            const nextFeatured = editorStore()?.getEditedPostAttribute?.('featured_media');
            const nextImage = currentImage();
            if (nextTitle !== lastEditorTitle || nextFeatured !== lastFeatured || nextImage !== lastImage) refresh();
        }});
        refresh();
    }
    function scan() { document.querySelectorAll(selector).forEach(init); }
    function eachMounted(fn) { document.querySelectorAll(selector).forEach(root => { const state = mounted.get(root); if (state) fn(state); }); }
    function start() {
        scan();
        document.addEventListener('input', event => {
            if (['title', 'name'].includes(event.target.id)) eachMounted(state => state.refresh());
        });
        // Classic featured-image AJAX can replace the metabox contents; Gutenberg
        // may insert the legacy metabox after DOMContentLoaded.
        const observer = new MutationObserver(records => {
            if (records.some(record => Array.from(record.addedNodes).some(node => node.nodeType === 1 && (node.matches?.(selector) || node.querySelector?.(selector))))) scan();
            if (records.some(record => record.target.closest?.('#postimagediv'))) eachMounted(state => state.refresh());
        });
        observer.observe(document.documentElement, {childList: true, subtree: true});
        // Read the block-editor store only. Never dispatch REST meta edits from this form.
        window.wp?.data?.subscribe?.(() => eachMounted(state => state.storeChanged()));
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
})();
