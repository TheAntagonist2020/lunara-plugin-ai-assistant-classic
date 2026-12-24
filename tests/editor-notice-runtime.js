/**
 * The editor box shows the server's notice in place of "Ready."
 *
 * The notice says that another model than the saved one wrote the reply. This
 * test runs the editor script against a small stand-in for the page.
 *
 * Run: node tests/editor-notice-runtime.js
 */
'use strict';

const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'assets', 'classic-editor.js'), 'utf8');

/** Click Generate, answer with the given reply, and read what the box shows. */
async function generate(ok, data) {
    const elements = {};
    const element = () => ({
        value: '',
        textContent: '',
        listeners: {},
        classList: { toggle(name, on) { this[name] = on; } },
        addEventListener(type, listener) { this.listeners[type] = listener; },
        getAttribute: () => 'review',
        querySelector: (selector) => (elements[selector] = elements[selector] || element()),
    });
    const root = element();
    let start;

    vm.runInNewContext(source, {
        document: {
            querySelector: (selector) => (selector === '#lunara-ai-classic-root' ? root : null),
            addEventListener: (type, listener) => { start = listener; },
        },
        window: { fetch: async () => ({ ok, json: async () => data }) },
        LunaraAIClassic: { restUrl: '', nonce: '', i18n: { ready: 'Ready.', working: 'Working...', failed: 'Request failed.' } },
    });
    start();
    elements['.lunara-ai-classic-generate'].listeners.click();
    await new Promise(setImmediate);

    const status = elements['.lunara-ai-classic-status'];
    return {
        status: status.textContent,
        isError: status.classList['is-error'],
        result: elements['.lunara-ai-classic-result'].textContent,
    };
}

(async () => {
    assert.deepStrictEqual(
        await generate(true, { text: 'A title.', model: 'default-model', notice: 'Another model wrote this reply.' }),
        { status: 'Another model wrote this reply.', isError: false, result: 'A title.' },
        'A notice must stand in the status line, next to the reply.'
    );
    assert.deepStrictEqual(
        await generate(true, { text: 'A title.', model: 'saved-model', notice: '' }),
        { status: 'Ready.', isError: false, result: 'A title.' },
        'Without a notice the status line must say "Ready."'
    );
    assert.deepStrictEqual(
        await generate(false, { message: 'The provider declined this request.' }),
        { status: 'The provider declined this request.', isError: true, result: '' },
        'An error must show its message and no reply.'
    );
    console.log('Editor notice test passed.');
})();
