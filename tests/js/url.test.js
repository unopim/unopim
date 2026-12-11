import { test } from 'node:test';
import assert from 'node:assert/strict';
import { isSameOrigin } from '../../packages/Webkul/Admin/src/Resources/assets/js/utils/url.js';

const base = 'https://pim.example.com/admin/dashboard';

test('isSameOrigin accepts relative and absolute urls on the same origin', () => {
    assert.equal(isSameOrigin('/admin/login', base), true);
    assert.equal(isSameOrigin('https://pim.example.com/admin/login', base), true);
});

test('isSameOrigin rejects another host, scheme or port', () => {
    assert.equal(isSameOrigin('https://idp.example.com/application/o/unopim/end-session/', base), false);
    assert.equal(isSameOrigin('http://pim.example.com/admin/login', base), false);
    assert.equal(isSameOrigin('https://pim.example.com:8443/admin/login', base), false);
});

test('isSameOrigin treats an unparsable url as another origin', () => {
    assert.equal(isSameOrigin('http://[invalid', base), false);
});
