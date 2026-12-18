const { expect } = require('@playwright/test');
const { xsrfToken } = require('./category-field-helpers');

const BASE = (process.env.BASE_URL || 'http://127.0.0.1:8000').replace(/\/$/, '');

const CHANNELS_PATH = '/admin/settings/channels';

/** Build authenticated headers for the admin JSON endpoints. */
async function jsonHeaders(page) {
  return {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
    'X-XSRF-TOKEN': await xsrfToken(page.context()),
  };
}

/** Find a channel's id by its code through the channel grid. */
async function channelIdByCode(page, code) {
  const grid = await page.request.get(`${BASE}${CHANNELS_PATH}`, {
    headers: await jsonHeaders(page),
    params: { 'filters[code][]': code },
  });

  return ((await grid.json()).records ?? []).find((record) => record.code === code)?.id;
}

/** Read the root category, locale and currency ids the default channel is saved with from its edit form. */
async function defaultChannelForm(page) {
  await page.goto(`${BASE}${CHANNELS_PATH}/edit/${await channelIdByCode(page, 'default')}`, { waitUntil: 'load' });

  const field = async (name) => {
    const inputs = page.locator(`input[name="${name}"]`);

    await expect.poll(async () => (await inputs.evaluateAll((nodes) => nodes.map((node) => node.value))).some(Boolean)).toBe(true);

    return (await inputs.evaluateAll((nodes) => nodes.map((node) => node.value))).find(Boolean);
  };

  return {
    root_category_id: await field('root_category_id'),
    locales: (await field('locales')).split(',').filter(Boolean),
    currencies: (await field('currencies')).split(',').filter(Boolean),
  };
}

/**
 * Create a channel through the store endpoint, by ids, without driving the channel form's pickers.
 *
 * @returns {Promise<number>} the new channel's id
 */
async function createChannelRecord(page, { code, name, rootCategoryId, locales, currencies }) {
  const response = await page.request.post(`${BASE}${CHANNELS_PATH}/create`, {
    headers: await jsonHeaders(page),
    maxRedirects: 0,
    form: {
      code,
      root_category_id: rootCategoryId,
      locales: locales.join(','),
      currencies: currencies.join(','),
      'en_US[name]': name ?? code,
    },
  });

  expect(response.status(), await response.text()).toBeLessThan(400);

  const id = await channelIdByCode(page, code);

  expect(id, `The channel ${code} was not created.`).toBeTruthy();

  return id;
}

module.exports = { channelIdByCode, createChannelRecord, defaultChannelForm, jsonHeaders };
