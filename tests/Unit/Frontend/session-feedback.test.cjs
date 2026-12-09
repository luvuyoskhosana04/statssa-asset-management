const test = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');
const script = fs.readFileSync(path.join(__dirname, '../../../public/js/session-feedback.js'), 'utf8');

function workspace() {
    const listeners = {}, notices = [];
    let errorHandler, registrations = 0, reloads = 0;
    const document = {
        currentScript: {dataset: {message: 'Expired session', help: 'Entries remain here', refresh: 'Reload page'}},
        getElementById(id) { return id === 'main' ? {prepend: node => notices.push(node)} : notices.find(node => node.id === id); },
        createElement(tag) { return {tag, children: [], handlers: {}, setAttribute() {}, append(...nodes) { this.children.push(...nodes); }, addEventListener(name, callback) { this.handlers[name] = callback; }}; },
        addEventListener(name, callback) { listeners[name] = callback; }
    };
    const window = {
        Livewire: {interceptRequest(callback) { registrations++; callback({onError: handler => { errorHandler = handler; }}); }},
        location: {reload() { reloads++; }},
        addEventListener(name, callback) { listeners[name] = callback; }
    };
    vm.runInNewContext(script, {document, window});
    return {notices, listeners, error: options => errorHandler(options), registrations: () => registrations, reloads: () => reloads};
}

test('expired background requests suppress the full-page error frame and show one notice without reloading', () => {
    const page = workspace();
    let prevented = 0;
    for (let i = 0; i < 3; i++) page.error({response: {status: 419}, preventDefault() { prevented++; }});
    assert.equal(prevented, 3);
    assert.equal(page.notices.length, 1);
    assert.equal(page.reloads(), 0);
    assert.equal(page.notices[0].children.some(node => node.tag === 'iframe'), false);
    page.notices[0].children[2].handlers.click();
    assert.equal(page.reloads(), 1);
});

test('other errors retain their normal handling and initialization does not register twice', () => {
    const page = workspace();
    page.error({response: {status: 500}, preventDefault() { assert.fail('Unrelated error was intercepted'); }});
    page.listeners['livewire:init']();
    assert.equal(page.notices.length, 0);
    assert.equal(page.registrations(), 1);
});

test('checkout session errors can show the same notice while preserving the open page', () => {
    const page = workspace();
    page.listeners['ui:session-expired']();
    assert.equal(page.notices.length, 1);
    assert.equal(page.reloads(), 0);
});
