import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const view = path.resolve(
    path.dirname(fileURLToPath(import.meta.url)),
    '../../packages/Webkul/ProductPassport/src/Resources/views/admin/catalog/products/edit/passport-panel.blade.php',
);

function panelScript(channelId) {
    const html = fs.readFileSync(view, 'utf8');
    const match = html.match(/<script>\s*([\s\S]*?)<\/script>/);

    assert.ok(match, 'passport panel inline script is present');

    let source = match[1]
        .replace(/\{\{--[\s\S]*?--\}\}/g, '')
        .replace(/\{\{\s*\$passportChannel->id\s*\}\}/g, String(channelId))
        .replace(/\{\{\s*route\([^}]*\)\s*\}\}/g, '/admin/catalog/passports/publish/1')
        .replace(/\{\{\s*csrf_token\(\)\s*\}\}/g, 'csrf-token');

    let out = '';
    let cursor = 0;

    while (cursor < source.length) {
        const at = source.indexOf('@json(', cursor);

        if (at === -1) {
            out += source.slice(cursor);
            break;
        }

        out += source.slice(cursor, at);

        let index = at + '@json('.length;
        let depth = 1;
        let quote = null;

        while (index < source.length && depth > 0) {
            const char = source[index];

            if (quote) {
                if (char === '\\') {
                    index++;
                } else if (char === quote) {
                    quote = null;
                }
            } else if (char === "'" || char === '"') {
                quote = char;
            } else if (char === '(') {
                depth++;
            } else if (char === ')') {
                depth--;
            }

            index++;
        }

        out += '"label"';
        cursor = index;
    }

    return out;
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

    const panel = (channelId) => makeElement({
        classes: ['passport-panel'],
        dataset: {
            channelId: String(channelId),
            currentLocaleId: '39',
            currentLocaleCode: 'en_US',
            channelCode: 'channel-' + channelId,
            republishUrl: '',
        },
    });

    const state = { panel: panel(1) };

    const document = {
        getElementById(id) {
            return id === 'passport-panel' ? state.panel : null;
        },
        querySelector() {
            return null;
        },
        querySelectorAll() {
            return [];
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
        app: {
            config: {
                globalProperties: {
                    $emitter: { emit() {} },
                },
            },
        },
        addEventListener(type, handler) {
            add(windowListeners, type, handler);
        },
        removeEventListener(type, handler) {
            remove(windowListeners, type, handler);
        },
        dispatchEvent() {},
    };

    const context = vm.createContext({
        window,
        document,
        fetch(url, options) {
            requests.push({ url, body: JSON.parse(options.body) });

            return new Promise(() => {});
        },
        setTimeout,
        clearTimeout,
        console,
    });

    const run = (channelId) => {
        vm.runInContext(panelScript(channelId), context);
    };

    const navigateTo = (channelId) => {
        document.dispatch({ type: 'unopim:navigate:before' });
        state.panel = panel(channelId);
        run(channelId);
    };

    const click = (selector, dataset = {}) => {
        const button = makeElement({
            classes: [selector],
            dataset: { localeId: '39', ...dataset },
            textContent: 'Re-publish',
        });

        document.dispatch({ type: 'click', target: button, defaultPrevented: false, button: 0 });

        return button;
    };

    return {
        state,
        document,
        window,
        requests,
        documentListeners,
        windowListeners,
        run,
        navigateTo,
        click,
        panel,
    };
}

test('publishing sends the active channel and drops the old handler after an ajax channel switch', () => {
    const harness = createHarness();

    harness.run(1);
    harness.navigateTo(2);

    harness.click('passport-publish-btn');

    assert.equal(harness.requests.length, 1);
    assert.deepEqual(harness.requests[0].body, { channel_id: 2, locale_ids: [39] });
    assert.equal((harness.documentListeners.get('click') ?? []).length, 2);
    assert.equal((harness.documentListeners.get('unopim:navigate:before') ?? []).length, 1);
    assert.equal((harness.windowListeners.get('passport:readiness') ?? []).length, 1);

    for (const channelId of [1, 2, 3, 2]) {
        const before = harness.requests.length;

        harness.navigateTo(channelId);
        harness.click('passport-publish-btn');

        const last = harness.requests[harness.requests.length - 1];

        assert.equal(harness.requests.length, before + 1);
        assert.equal(last.body.channel_id, channelId);
        assert.equal((harness.documentListeners.get('click') ?? []).length, 2);
        assert.equal((harness.windowListeners.get('passport:readiness') ?? []).length, 1);
    }

    assert.equal(harness.requests.length, 5);
});

test('publishing reads the active channel id from the panel on click', () => {
    const harness = createHarness();

    harness.run(2);
    harness.state.panel.dataset.channelId = '3';

    harness.click('passport-publish-btn');

    assert.equal(harness.requests.length, 1);
    assert.deepEqual(harness.requests[0].body, { channel_id: 3, locale_ids: [39] });
});

test('publishing all locales sends the active channel and drops old handlers too', () => {
    const harness = createHarness();

    harness.run(1);
    harness.navigateTo(3);
    harness.click('passport-publish-all-btn', { localeIds: JSON.stringify([39, 58]) });

    assert.equal(harness.requests.length, 1);
    assert.deepEqual(harness.requests[0].body, { channel_id: 3, locale_ids: [39, 58] });
    assert.equal((harness.documentListeners.get('click') ?? []).length, 2);
});
