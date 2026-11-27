(function (wp) {
    const { registerPlugin } = wp.plugins;
    const PluginDocumentSettingPanel = (wp.editor || {}).PluginDocumentSettingPanel || (wp.editPost || {}).PluginDocumentSettingPanel;
    if (!PluginDocumentSettingPanel) return;
    const { TextareaControl, TextControl, Button, CheckboxControl } = wp.components;
    const { useSelect, dispatch, select } = wp.data;
    const el = wp.element.createElement;

    const Counter = ({ value, min, goodMax, hardMax }) => {
        const count = Array.from(value).length;
        let label = 'good', color = '#1f7a1f';
        if (count < min) { label = 'short'; color = '#b26b00'; }
        if (count > goodMax) { label = 'long'; color = '#b26b00'; }
        if (count > hardMax) { label = 'too long'; color = '#b00020'; }
        return el('div', { style: { fontSize: '12px', marginTop: '4px', color } }, `${count} chars • ${label}`);
    };

    const Panel = () => {
        const { meta, postTitle } = useSelect(store => {
            const editor = store('core/editor');
            return {
                meta: editor.getEditedPostAttribute('meta') || {},
                postTitle: editor.getEditedPostAttribute('title') || '',
            };
        }, []);
        const title = meta._xseo_title || '';
        const description = meta._xseo_description || '';
        const canonical = meta._xseo_canonical || '';
        const noindex = meta._xseo_noindex === true;
        const siteName = (window.XSEO_VARS || {}).siteName || '';
        const rawTitle = typeof postTitle === 'string' ? postTitle : (postTitle.raw || '');
        const placeholder = [wp.htmlEntities.decodeEntities(rawTitle).trim(), siteName].filter(Boolean).join(' - ');

        const setMeta = changes => {
            const current = select('core/editor').getEditedPostAttribute('meta') || {};
            dispatch('core/editor').editPost({ meta: { ...current, ...changes } });
        };

        return el(PluginDocumentSettingPanel, { name: 'xenios-seo-panel', title: 'Xenios SEO', className: 'xseo-panel' },
            el('div', { style: { display: 'flex', gap: '6px', alignItems: 'flex-end' } },
                el('div', { style: { flex: '1 1 0', minWidth: 0 } },
                    el(TextControl, { label: 'Meta Title', value: title, placeholder,
                        __nextHasNoMarginBottom: true,
                        onChange: value => setMeta({ _xseo_title: value }) })
                ),
                el(Button, { variant: 'secondary', disabled: !placeholder,
                    onClick: () => setMeta({ _xseo_title: placeholder }) }, 'Use placeholder')
            ),
            el(Counter, { value: title, min: 30, goodMax: 65, hardMax: 300 }),
            el(TextareaControl, { label: 'Meta Description', value: description, rows: 3,
                onChange: value => setMeta({ _xseo_description: value }) }),
            el(Counter, { value: description, min: 120, goodMax: 160, hardMax: 1000 }),
            el(TextControl, { label: 'Canonical URL', type: 'url', value: canonical,
                help: 'Leave empty to use the default WordPress canonical URL.',
                onChange: value => setMeta({ _xseo_canonical: value }) }),
            el(CheckboxControl, { label: 'Noindex', checked: noindex,
                help: 'Discourage search engines from indexing this page.',
                onChange: value => setMeta({ _xseo_noindex: value }) }),
            el(Button, { variant: 'secondary', style: { marginTop: 8 },
                onClick: () => setMeta({ _xseo_title: '', _xseo_description: '', _xseo_canonical: '', _xseo_noindex: false }) }, 'Clear Custom Fields')
        );
    };
    registerPlugin('xenios-seo', { render: Panel, icon: 'visibility' });
})(window.wp);
