// Lightweight Gutenberg smoke test, like Reservations frontend-flow.cjs.
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const path = require('node:path');
let meta = { _xseo_title: '', _xseo_description: 'Original', other: 'keep' };
let postTitle = 'First title';
let registered, dispatched = 0;
const editor = { getEditedPostAttribute(key) { return key === 'meta' ? meta : postTitle; } };
const wp = {
    plugins: { registerPlugin(name, options) { assert.equal(name, 'xenios-seo'); registered = options; } },
    editor: { PluginDocumentSettingPanel: 'Panel' },
    components: { TextControl: 'TextControl', TextareaControl: 'TextareaControl', Button: 'Button', CheckboxControl: 'CheckboxControl' },
    htmlEntities: { decodeEntities: value => value.replaceAll('&amp;', '&') },
    data: {
        useSelect: fn => fn(() => editor),
        select: () => editor,
        dispatch: () => ({ editPost({ meta: next }) { meta = next; dispatched++; } }),
    },
    element: { createElement(type, props, ...children) { return typeof type === 'function' ? type(props || {}) : { type, props: props || {}, children }; } },
};
vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../assets/admin.js'), 'utf8'), { window: { wp, XSEO_VARS: { siteName: 'Xenios' } } });
const flatten = node => typeof node === 'object' && node !== null ? [node, ...node.children.flatMap(flatten)] : [];
const render = () => flatten(registered.render());
const field = (tree, type) => tree.find(node => node.type === type);
const button = (tree, text) => tree.find(node => node.type === 'Button' && node.children[0] === text);
let tree = render();
assert.equal(field(tree, 'TextControl').props.placeholder, 'First title - Xenios');
postTitle = 'New &amp; revised';
tree = render();
assert.equal(field(tree, 'TextControl').props.placeholder, 'New & revised - Xenios');
button(tree, 'Use placeholder').props.onClick();
assert.equal(meta._xseo_title, 'New & revised - Xenios');
assert.equal(meta.other, 'keep');
assert.equal(meta._xseo_description, 'Original');
field(render(), 'TextareaControl').props.onChange('Description update');
assert.equal(meta._xseo_description, 'Description update');
assert.equal(meta._xseo_title, 'New & revised - Xenios');
field(render(), 'TextControl').props.onChange('😀'.repeat(30));
assert(render().some(node => node.children.includes('30 chars • good') && node.props.style.color === '#1f7a1f'));
field(render(), 'TextControl').props.onChange('a'.repeat(301));
assert(render().some(node => node.children.includes('301 chars • too long') && node.props.style.color === '#b00020'));
const canonicalField = tree => tree.find(node => node.type === 'TextControl' && node.props.label === 'Canonical URL');
assert.equal(canonicalField(render()).props.value, '');
assert.equal(field(render(), 'CheckboxControl').props.checked, false);
canonicalField(render()).props.onChange('https://example.test/canonical/');
field(render(), 'CheckboxControl').props.onChange(true);
assert.equal(meta._xseo_canonical, 'https://example.test/canonical/');
assert.equal(meta._xseo_noindex, true);
assert.equal(field(render(), 'CheckboxControl').props.checked, true);
assert.equal(meta._xseo_description, 'Description update');
const count = dispatched;
button(render(), 'Clear Custom Fields').props.onClick();
assert.equal(dispatched, count + 1);
assert.equal(meta._xseo_title, '');
assert.equal(meta._xseo_description, '');
assert.equal(meta.other, 'keep');
assert.equal(meta._xseo_canonical, '');
assert.equal(meta._xseo_noindex, false);
console.log('PASS: Gutenberg placeholder, live title, counters, canonical/noindex updates and atomic clear.');
require('./schema-admin-flow.cjs');
