import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import test from 'node:test';
import vm from 'node:vm';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const source = fs.readFileSync(path.join(root, 'resources/js/app.js'), 'utf8');
const start = source.indexOf('    const request = async (url, options = {}) => {', source.indexOf('const initializeWebPush'));
const end = source.indexOf('    const sync = async () => {', start);

const makeRequest = (response) => {
    const context = {
        panel: { dataset: { testUrl: '/member/web-push/test' } },
        document: { querySelector: () => ({ content: 'csrf-token' }) },
        fetch: async () => response,
    };
    vm.runInNewContext(`${source.slice(start, end)}\nglobalThis.sendRequest = request;`, context);
    return context.sendRequest;
};

test('a hosting error on the push test shows its HTTP status instead of a save error', async () => {
    const request = makeRequest({ ok: false, status: 503, json: async () => { throw new SyntaxError('HTML response'); } });
    await assert.rejects(request('/member/web-push/test', { method: 'POST' }), /Test notification failed \(HTTP 503\)/);
});

test('a rejected push shows the recovery action and safe provider code', async () => {
    const request = makeRequest({ ok: false, status: 502, json: async () => ({ message: 'The push service did not accept the test notification.', code: 'push_rejected_410' }) });
    await assert.rejects(request('/member/web-push/test', { method: 'POST' }), /Turn notifications off and on, then try again\. push_rejected_410/);
});

test('an expired browser subscription is replaced and tested once more', async () => {
    const listeners = new Map();
    const calls = [];
    const status = { textContent: '' };
    const button = { disabled: true, textContent: '' };
    const testButton = { disabled: true, hidden: true };
    let removed = false;
    const oldSubscription = {
        endpoint: 'https://push.example/old',
        unsubscribe: async () => { removed = true; subscription = null; return true; },
    };
    const replacement = {
        endpoint: 'https://push.example/new',
        toJSON: () => ({ endpoint: 'https://push.example/new', keys: { p256dh: 'key', auth: 'auth' } }),
    };
    let subscription = oldSubscription;
    const registration = { pushManager: {
        getSubscription: async () => subscription,
        subscribe: async () => { subscription = replacement; return replacement; },
    } };
    const panel = {
        dataset: { statusUrl: '/status', storeUrl: '/store', destroyUrl: '/destroy', testUrl: '/test' },
        querySelector: (selector) => ({ '[data-web-push-toggle]': button, '[data-web-push-test]': testButton, '[data-web-push-status]': status })[selector],
    };
    const context = {
        panel,
        pageCleanups: [],
        document: { querySelector: (selector) => selector === '[data-web-push]' ? panel : { content: 'csrf-token' } },
        navigator: { serviceWorker: { register: async () => registration } },
        window: { PushManager: { supportedContentEncodings: ['aes128gcm'] }, Notification: {}, setTimeout: () => {} },
        addPageListener: (target, name, handler) => listeners.set(target === testButton ? `test-${name}` : name, handler),
        fetch: async (url, options) => {
            calls.push({ url, body: options.body ? JSON.parse(options.body) : null });
            if (url === '/status') return { ok: true, json: async () => ({ data: { configured: true, public_key: 'AQ' } }) };
            if (url === '/store') return { ok: true, json: async () => ({ data: { status: 'subscribed' } }) };
            const testCalls = calls.filter((call) => call.url === '/test');
            return testCalls.length === 1
                ? { ok: false, status: 502, json: async () => ({ code: 'push_rejected_410', message: 'The push service rejected the subscription.' }) }
                : { ok: true, json: async () => ({ data: { test_id: 'new-test' } }) };
        },
        atob: (value) => Buffer.from(value, 'base64').toString('binary'),
        Uint8Array,
    };
    const startWebPush = source.indexOf('const initializeWebPush = () => {');
    const endWebPush = source.indexOf('const initializePage =', startWebPush);
    vm.runInNewContext(`${source.slice(startWebPush, endWebPush)}\ninitializeWebPush();`, context);
    await new Promise((resolve) => setImmediate(resolve));
    await listeners.get('test-click')();

    assert.equal(removed, true);
    assert.deepEqual(calls.filter((call) => call.url === '/test').map((call) => call.body.endpoint), [oldSubscription.endpoint, replacement.endpoint]);
    assert.equal(calls.filter((call) => call.url === '/store').length, 1);
    assert.match(status.textContent, /Push service accepted the test/);
});
