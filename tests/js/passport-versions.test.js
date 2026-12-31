import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const view = path.resolve(
    path.dirname(fileURLToPath(import.meta.url)),
    '../../packages/Webkul/ProductPassport/src/Resources/views/admin/versions/index.blade.php',
);

function versionsScript() {
    const html = fs.readFileSync(view, 'utf8');
    const match = html.match(/<script>\s*([\s\S]*?)<\/script>/);

    assert.ok(match, 'versions page inline script is present');

    return match[1]
        .replace(/\{\{\s*csrf_token\(\)\s*\}\}/g, 'csrf-token')
        .replace(/@json\(trans\([^)]*\)\)/g, '"Republishing"');
}

function makeElement({ classes = [], dataset = {}, textContent = '' } = {}) {
    return {
        classes,
        dataset,
        disabled: false,
        textContent,
        closest(selector) {
            if (selector.startsWith('.')) {
                return this.classes.includes(selector.slice(1)) ? this : null;
            }

            return null;
        },
    };
}

function createHarness() {
    const documentListeners = new Map();
    const windowListeners = new Map();
    const requests = [];

    const add = (map, type, handler) => {
        const handlers = map.get(type) ?? [];

        if (! handlers.includes(handler)) {
            handlers.push(handler);
        }

        map.set(type, handlers);
    };

    const remove = (map, type, handler) => {
        map.set(type, (map.get(type) ?? []).filter((entry) => entry !== handler));
    };

    const makeContainer = (republishUrl) => makeElement({
        classes: ['passport-versions'],
        dataset: { republishUrl },
    });

    let container = makeContainer('/admin/catalog/passports/1/versions/republish');

    const document = {
        getElementById(id) {
            return id === 'passport-versions' ? container : null;
        },
        addEventListener(type, handler) {
            add(documentListeners, type, handler);
        },
        removeEventListener(type, handler) {
            remove(documentListeners, type, handler);
        },
        dispatch(event) {
            [...(documentListeners.get(event.type) ?? [])].forEach((handler) => handler(event));
        },
    };

    const window = {
        location: { href: '' },
        addEventListener(type, handler) {
            add(windowListeners, type, handler);
        },
        removeEventListener(type, handler) {
            remove(windowListeners, type, handler);
        },
    };

    const context = vm.createContext({
        window,
        document,
        fetch(url, options) {
            requests.push({ url, body: JSON.parse(options.body) });

            return new Promise(() => {});
        },
        console,
    });

    const run = (republishUrl) => {
        container.dataset.republishUrl = republishUrl;
        vm.runInContext(versionsScript(), context);
    };

    const navigateTo = (republishUrl) => {
        document.dispatch({ type: 'unopim:navigate:before' });
        container = makeContainer(republishUrl);
        run(republishUrl);
    };

    const click = (versionId = '7') => {
        const button = makeElement({
            classes: ['passport-republish-btn'],
            dataset: { versionId: String(versionId) },
            textContent: 'Re-publish',
        });

        document.dispatch({ type: 'click', target: button, defaultPrevented: false, button: 0 });

        return button;
    };

    return {
        document,
        window,
        requests,
        documentListeners,
        windowListeners,
        run,
        navigateTo,
        click,
        setRepublishUrl(url) {
            container.dataset.republishUrl = url;
        },
    };
}

test('republishing sends the active versions page url and drops the old handler after navigation', () => {
    const harness = createHarness();

    harness.run('/admin/catalog/passports/1/versions/republish');
    harness.navigateTo('/admin/catalog/passports/2/versions/republish');
    harness.click(7);

    assert.equal(harness.requests.length, 1);
    assert.equal(harness.requests[0].url, '/admin/catalog/passports/2/versions/republish');
    assert.deepEqual(harness.requests[0].body, { version_id: 7 });
    assert.equal((harness.documentListeners.get('click') ?? []).length, 1);
    assert.equal((harness.documentListeners.get('unopim:navigate:before') ?? []).length, 1);

    harness.setRepublishUrl('/admin/catalog/passports/2/versions/republish?changed=1');
    harness.click(8);

    assert.equal(harness.requests.length, 2);
    assert.equal(harness.requests[1].url, '/admin/catalog/passports/2/versions/republish?changed=1');
    assert.deepEqual(harness.requests[1].body, { version_id: 8 });
});
