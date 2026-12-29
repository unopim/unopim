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

function createHarness(options = {}) {
    const documentListeners = new Map();
    const windowListeners = new Map();
    const requests = [];
    const flashes = [];
    const windowEvents = [];
    const elements = options.elements ?? {};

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
        querySelector(selector) {
            return elements[selector] ?? null;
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
                    $emitter: {
                        emit(type, payload) {
                            if (type === 'add-flash') {
                                flashes.push(payload);
                            }
                        },
                    },
                },
            },
        },
        addEventListener(type, handler) {
            add(windowListeners, type, handler);
        },
        removeEventListener(type, handler) {
            remove(windowListeners, type, handler);
        },
        dispatchEvent(event) {
            windowEvents.push(event);
        },
    };

    const context = vm.createContext({
        window,
        document,
        fetch(url, fetchOptions) {
            requests.push({
                url,
                method: fetchOptions?.method ?? 'GET',
                body: fetchOptions?.body ? JSON.parse(fetchOptions.body) : null,
            });

            if (options.fetch) {
                return options.fetch(url, fetchOptions);
            }

            return new Promise(() => {});
        },
        setTimeout: options.setTimeout ?? setTimeout,
        clearTimeout: options.clearTimeout ?? clearTimeout,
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
        flashes,
        windowEvents,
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

const flush = () => new Promise((resolve) => setImmediate(resolve));

test('a running publish poll stops when the panel navigates away', async () => {
    const elements = {
        '[data-passport-version="39"]': makeElement({ textContent: '1' }),
        '[data-passport-published-at="39"]': makeElement({ textContent: 'old' }),
        '[data-passport-summary]': makeElement({ textContent: 'summary' }),
    };
    const timers = [];
    let attemptCalls = 0;
    let attemptHandler = () => Promise.resolve({ ok: true, json: async () => ({ settled: false }) });

    const harness = createHarness({
        elements,
        setTimeout(fn) {
            timers.push(fn);

            return timers.length;
        },
        clearTimeout() {},
        fetch(url, fetchOptions) {
            if (fetchOptions?.method === 'POST') {
                return Promise.resolve({ ok: true, json: async () => ({ attempt_url: '/attempt/1' }) });
            }

            attemptCalls++;

            return attemptHandler();
        },
    });

    harness.run(1);
    harness.click('passport-publish-btn');
    await flush();

    assert.equal(attemptCalls, 1);
    assert.equal(timers.length, 1);

    harness.navigateTo(2);
    timers.shift()();
    await flush();

    assert.equal(attemptCalls, 1);

    let settleAttempt;

    attemptHandler = () => new Promise((resolve) => {
        settleAttempt = resolve;
    });

    harness.click('passport-publish-btn');
    await flush();

    assert.equal(attemptCalls, 2);

    harness.navigateTo(3);
    settleAttempt({
        ok: true,
        json: async () => ({
            settled: true,
            status: 'published',
            locales: [{ locale_id: 39, version: 99, published: true, published_at: 'new' }],
        }),
    });
    await flush();

    assert.equal(elements['[data-passport-version="39"]'].textContent, '1');
    assert.equal(elements['[data-passport-published-at="39"]'].textContent, 'old');
    assert.equal(harness.windowEvents.length, 0);
    assert.equal(harness.flashes.length, 0);

    let rejectAttempt;

    attemptHandler = () => new Promise((resolve, reject) => {
        rejectAttempt = reject;
    });

    harness.click('passport-publish-btn');
    await flush();
    harness.navigateTo(4);
    rejectAttempt(new Error('aborted'));
    await flush();

    assert.equal(harness.flashes.length, 0);
});
