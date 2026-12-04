const { randomInt } = require('crypto');
const { test, expect, HIDE_WIDGET_SCRIPT } = require('../../utils/fixtures');
const { clickSave, clickSaveAndExpect, closeDropdown, generateUid, gotoPage } = require('../../utils/helpers');
const { fillRequiredProductFields } = require('../../utils/gallery-helpers');
const { xsrfToken } = require('../../utils/category-field-helpers');

const BASE = (process.env.BASE_URL || 'http://127.0.0.1:8000').replace(/\/$/, '');
const adminUrl = (path) => `${BASE}${path}`;

const CURRENCIES_PATH = '/admin/settings/currencies';
const CHANNELS_PATH = '/admin/settings/channels';
const PRODUCTS_PATH = '/admin/catalog/products';

const STORED_SYMBOL = 'Ƶ';
const EDITED_SYMBOL = 'Ꞁ';

function codeWithoutLocaleSymbol() {
  const isoCodes = new Set(Intl.supportedValuesOf('currency'));
  const letters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
  let code;

  do {
    code = Array.from({ length: 3 }, () => letters[randomInt(26)]).join('');
  } while (isoCodes.has(code));

  return code;
}

async function jsonHeaders(page) {
  return {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
    'X-XSRF-TOKEN': await xsrfToken(page.context()),
  };
}

async function gridRecords(page, path, params) {
  const response = await page.request.get(adminUrl(path), { headers: await jsonHeaders(page), params });

  expect(response.status()).toBe(200);

  return (await response.json()).records ?? [];
}

async function recordIdByCode(page, gridPath, code) {
  const records = await gridRecords(page, gridPath, { 'filters[code][]': code });

  return records.find((record) => record.code === code)?.id;
}

async function deleteRecord(page, gridPath, id) {
  if (id) {
    await page.request.delete(adminUrl(`${gridPath}/edit/${id}`), { headers: await jsonHeaders(page) });
  }
}

async function withAdminPage(browser, storageState, callback) {
  const context = await browser.newContext({ storageState });

  await context.addInitScript(HIDE_WIDGET_SCRIPT);

  try {
    await callback(await context.newPage());
  } finally {
    await context.close();
  }
}

async function createCurrency(page, code, symbol) {
  await gotoPage(page, adminUrl(CURRENCIES_PATH));
  await page.getByRole('button', { name: 'Create Currency' }).click();
  await page.locator('input[name="code"]').fill(code);
  await page.getByRole('textbox', { name: 'Symbol' }).fill(symbol);
  await page.fill('input[type="number"][name="decimal"]', '2');
  await page.locator('label[for="status"]').click();
  await clickSaveAndExpect(page, 'Save Currency', /Currency created successfully/i);
}

async function pickChannelOption(page, inputName, label, { exact = false } = {}) {
  const multiselect = page.locator('.multiselect').filter({ has: page.locator(`input[name="${inputName}"]`) });

  await multiselect.locator('.multiselect__tags').click();

  if (exact) {
    await multiselect.locator('input.multiselect__input').fill(label);
  }

  const option = multiselect.locator('.multiselect__option', { hasText: exact ? new RegExp(`^\\s*${label}\\s*$`) : label }).first();

  await option.waitFor({ state: 'visible', timeout: 10000 });
  await option.click();
  await closeDropdown(page);
}

/**
 * Record what the server and the channel form hold for the currency, so an intermittent
 * "No elements found" in CI can be traced to the data, the rendered page or the picker.
 */
async function currencyPickerDiagnostics(page, currencyCode) {
  const currencyRecords = await gridRecords(page, CURRENCIES_PATH, { 'filters[code][]': currencyCode }).catch((error) => String(error));
  const channelsHtml = await page.request.get(adminUrl(CHANNELS_PATH)).then((response) => response.text()).catch((error) => String(error));
  const encodedCode = `&quot;code&quot;:&quot;${currencyCode}&quot;`;

  const picker = await page.evaluate((code) => {
    const multiselect = [...document.querySelectorAll('.multiselect')].find((element) => element.querySelector('input[name="currencies"]'));

    if (! multiselect) {
      return { found: false };
    }

    const labels = [...multiselect.querySelectorAll('.multiselect__element')].map((element) => element.textContent.trim());

    return {
      found: true,
      search: multiselect.querySelector('input.multiselect__input')?.value ?? null,
      renderedOptions: labels.length,
      matching: labels.filter((label) => label.includes(code)),
    };
  }, currencyCode).catch((error) => String(error));

  return {
    currencyCode,
    url: page.url(),
    currencyRecords,
    channelsPageHasCurrency: typeof channelsHtml === 'string' && channelsHtml.includes(encodedCode),
    channelsPageCurrencyEntries: typeof channelsHtml === 'string' ? (channelsHtml.match(/&quot;decimal&quot;/g) ?? []).length : null,
    picker,
  };
}

async function createChannel(page, code, currencyCode) {
  try {
    await expect(async () => {
      await gotoPage(page, adminUrl(CHANNELS_PATH));
      await page.getByRole('button', { name: 'Create Channel' }).click();
      await page.getByRole('textbox', { name: 'Code' }).fill(code);
      await pickChannelOption(page, 'root_category_id', '[root]');
      await pickChannelOption(page, 'locales', 'English (United States)');
      await pickChannelOption(page, 'currencies', currencyCode, { exact: true });
    }).toPass({ intervals: [1000, 2000, 5000], timeout: 60000 });
  } catch (error) {
    const diagnostics = JSON.stringify(await currencyPickerDiagnostics(page, currencyCode), null, 2);

    console.log(`[currency-picker-diagnostics] ${diagnostics}`);
    await test.info().attach('currency-picker-diagnostics', { body: diagnostics, contentType: 'application/json' });

    throw error;
  }

  await clickSaveAndExpect(page, 'Save Channel', /Channel created successfully/i);
}

async function createSimpleProduct(page, sku) {
  const response = await page.request.post(adminUrl(`${PRODUCTS_PATH}/create`), {
    headers: await jsonHeaders(page),
    data: { type: 'simple', attribute_family_id: 1, sku },
  });
  const body = await response.json();
  const id = String(body.data?.redirect_url ?? body.redirect_url ?? '').match(/products\/edit\/(\d+)/)?.[1];

  expect(response.ok(), JSON.stringify(body)).toBeTruthy();

  return Number(id);
}

async function updateCurrencySymbol(page, id, symbol) {
  await gotoPage(page, adminUrl(`${CURRENCIES_PATH}/edit/${id}`));
  await page.locator('input[name="symbol"]').fill(symbol);
  await clickSaveAndExpect(page, 'Save Currency', /Currency updated successfully/i);
}

function priceSymbol(page, currencyCode) {
  return page.locator(`#price_${currencyCode}`).locator('xpath=preceding-sibling::span[1]');
}

async function openProductOnChannel(page, productId, channelCode) {
  await gotoPage(page, adminUrl(`${PRODUCTS_PATH}/edit/${productId}?channel=${channelCode}&locale=en_US`));
}

function stripTags(html) {
  let text = String(html ?? '');
  let previous;

  do {
    previous = text;
    text = text.replace(/<[^>]*>/g, '');
  } while (text !== previous);

  return text.trim();
}

test.describe.serial('Currency symbol shown for product prices', () => {
  const uid = generateUid();
  const currencyCode = codeWithoutLocaleSymbol();
  const channelCode = `symbol_${uid}`;
  const sku = `currency-symbol-${uid}`;
  const ids = {};

  test.beforeAll(async ({ browser, workerStorageState }) => {
    await withAdminPage(browser, workerStorageState, async (page) => {
      await createCurrency(page, currencyCode, STORED_SYMBOL);
      ids.currency = await recordIdByCode(page, CURRENCIES_PATH, currencyCode);
      await createChannel(page, channelCode, currencyCode);
      ids.product = await createSimpleProduct(page, sku);
    });
  });

  test.afterAll(async ({ browser, workerStorageState }) => {
    await withAdminPage(browser, workerStorageState, async (page) => {
      await gotoPage(page, adminUrl(CURRENCIES_PATH));
      await deleteRecord(page, PRODUCTS_PATH, ids.product);
      await deleteRecord(page, CHANNELS_PATH, await recordIdByCode(page, CHANNELS_PATH, channelCode));
      await deleteRecord(page, CURRENCIES_PATH, await recordIdByCode(page, CURRENCIES_PATH, currencyCode));
    });
  });

  test('price input shows the stored symbol instead of the currency code', async ({ adminPage }) => {
    await openProductOnChannel(adminPage, ids.product, channelCode);

    await expect(priceSymbol(adminPage, currencyCode)).toHaveText(STORED_SYMBOL);
  });

  test('product grid price column shows the stored symbol', async ({ adminPage }) => {
    await openProductOnChannel(adminPage, ids.product, channelCode);
    await fillRequiredProductFields(adminPage, `Currency symbol ${uid}`);
    await adminPage.locator(`#price_${currencyCode}`).fill('100');
    await clickSave(adminPage, 'Save Product');
    await expect(adminPage.locator('#app').getByText(/Product updated successfully/i)).toBeVisible({ timeout: 20000 });

    const records = await gridRecords(adminPage, PRODUCTS_PATH, new URLSearchParams([
      ['channel', channelCode],
      ['locale', 'en_US'],
      ['managedColumns[]', 'sku'],
      ['managedColumns[]', 'price'],
      ['filters[sku][]', sku],
    ]));
    const record = records.find((row) => row.sku === sku);

    expect(stripTags(record?.price)).toMatch(new RegExp(`^${STORED_SYMBOL} 100(\\.0+)?$`));
  });

  test('an edited symbol shows on the price input', async ({ adminPage }) => {
    await updateCurrencySymbol(adminPage, ids.currency, EDITED_SYMBOL);
    await openProductOnChannel(adminPage, ids.product, channelCode);

    await expect(priceSymbol(adminPage, currencyCode)).toHaveText(EDITED_SYMBOL);
  });

  test('a cleared symbol falls back to the currency code', async ({ adminPage }) => {
    await updateCurrencySymbol(adminPage, ids.currency, '');
    await openProductOnChannel(adminPage, ids.product, channelCode);

    await expect(priceSymbol(adminPage, currencyCode)).toHaveText(currencyCode);
  });
});
