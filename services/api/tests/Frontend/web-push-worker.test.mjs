import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import test from 'node:test';
import vm from 'node:vm';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');

test('a sample push displays once and confirms receipt to the open browser', async () => {
    const listeners = new Map();
    const displayed = [];
    const messages = [];
    const worker = {
        addEventListener: (name, listener) => listeners.set(name, listener),
        registration: { showNotification: async (title, options) => { displayed.push({ title, options }); } },
        location: { origin: 'https://ministry.example' },
    };
    const context = {
        self: worker,
        clients: { matchAll: async () => [{ postMessage: (message) => messages.push(message) }] },
        URL,
    };
    vm.runInNewContext(fs.readFileSync(path.join(root, 'public/service-worker.js'), 'utf8'), context);

    let completion;
    listeners.get('push')({
        data: { json: () => ({ title: 'Browser notification test', body: 'Test body', tag: 'unique-test', test_id: 'test-123' }) },
        waitUntil: (promise) => { completion = promise; },
    });
    await completion;

    assert.equal(displayed.length, 1);
    assert.equal(displayed[0].title, 'Browser notification test');
    assert.equal(displayed[0].options.tag, 'unique-test');
    assert.equal(messages.length, 1);
    assert.equal(messages[0].type, 'web-push-test-received');
    assert.equal(messages[0].test_id, 'test-123');
});
