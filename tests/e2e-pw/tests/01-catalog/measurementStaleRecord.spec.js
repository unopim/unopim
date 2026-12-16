const { test, expect } = require('../../utils/fixtures');
const { generateUid } = require('../../utils/helpers');
const { xsrfToken } = require('../../utils/category-field-helpers');

const FAMILIES_PATH = '/admin/measurement/families';
const UNIT_NOT_FOUND = 'Unit not found.';

/**
 * Build the headers an admin ajax call sends, so the endpoints answer with JSON.
 */
async function jsonHeaders(page) {
  return {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
    'X-XSRF-TOKEN': await xsrfToken(page.context()),
  };
}

/**
 * Create a family with one extra, deletable unit through the real endpoints and
 * return the family id with both codes.
 */
async function createFamilyWithUnit(page) {
  if (! (await xsrfToken(page.context()))) {
    await page.goto(FAMILIES_PATH, { waitUntil: 'load' });
  }

  const uid = generateUid();
  const familyCode = `qa_stale_fam_${uid}`;
  const unitCode = `QA_STALE_UNIT_${uid}`;

  const family = await page.request.post(FAMILIES_PATH, {
    headers: await jsonHeaders(page),
    data: { code: familyCode, standard_unit_code: 'METER', symbol: 'm' },
  });

  expect(family.ok()).toBeTruthy();

  const id = Number((await family.json()).data.redirect_url.match(/families\/(\d+)\/edit/)[1]);

  const unit = await page.request.post(`/admin/measurement/measurement-families/${id}/units`, {
    headers: await jsonHeaders(page),
    data: {
      code: unitCode,
      labels: { en_US: `Stale ${uid}` },
      symbol: 'qs',
      convert_from_standard: ['mul'],
      convert_value: ['1000'],
    },
  });

  expect(unit.ok()).toBeTruthy();

  return { id, familyCode, unitCode };
}

/**
 * Delete the unit the way a second tab would, without touching the open page.
 */
async function deleteUnitElsewhere(page, id, unitCode) {
  const response = await page.request.delete(`/admin/measurement/measurement-families/${id}/units/${unitCode}`, {
    headers: await jsonHeaders(page),
  });

  expect(response.ok()).toBeTruthy();
}

/**
 * Delete the family through the real endpoint, ignoring a family already gone.
 */
async function deleteFamily(page, id) {
  await page.request.delete(`${FAMILIES_PATH}/${id}`, { headers: await jsonHeaders(page) });
}

/**
 * Open the family edit page and return the grid row of the given unit.
 */
async function openUnitRow(page, id, unitCode) {
  await page.goto(`${FAMILIES_PATH}/${id}/edit`, { waitUntil: 'load' });

  const row = page.locator('#app .row').filter({ hasText: unitCode }).first();
  await expect(row).toBeVisible({ timeout: 15000 });

  return row;
}

/**
 * A unit deleted in another tab must answer with an error and leave the grid,
 * never a silent no-op or a success message.
 */
test.describe('Measurement unit deleted in another tab', () => {
  test.setTimeout(120000);

  let record;

  test.afterEach(async ({ adminPage }) => {
    if (record) {
      await deleteFamily(adminPage, record.id);
      record = null;
    }
  });

  test('saving a family deleted in another tab returns to the listing', async ({ adminPage }) => {
    record = await createFamilyWithUnit(adminPage);
    await openUnitRow(adminPage, record.id, record.unitCode);

    await adminPage.locator('#measurement_family_edit_form input[type="text"]:enabled').fill('Updated label');
    await deleteFamily(adminPage, record.id);

    const save = adminPage.waitForResponse((res) =>
      res.request().method() === 'POST' && new URL(res.url()).pathname === `${FAMILIES_PATH}/${record.id}`
    );
    await adminPage.locator('[data-unsaved-save]').click();

    expect((await save).status()).toBe(404);
    await expect(adminPage).toHaveURL((url) => url.pathname === FAMILIES_PATH);
  });

  test('refreshing stale units after the family was deleted returns to the listing', async ({ adminPage }) => {
    record = await createFamilyWithUnit(adminPage);
    const row = await openUnitRow(adminPage, record.id, record.unitCode);

    await deleteFamily(adminPage, record.id);
    await row.locator('span.icon-edit').click();

    await expect(adminPage).toHaveURL((url) => url.pathname === FAMILIES_PATH);
  });

  test('editing a stale unit row shows an error and drops the row', async ({ adminPage }) => {
    record = await createFamilyWithUnit(adminPage);

    const row = await openUnitRow(adminPage, record.id, record.unitCode);

    await deleteUnitElsewhere(adminPage, record.id, record.unitCode);

    const gridPath = `/admin/measurement/measurement-families/${record.id}/units`;
    let gridRequests = 0;
    adminPage.on('request', (request) => {
      if (request.method() === 'GET' && new URL(request.url()).pathname === gridPath) {
        gridRequests++;
      }
    });

    const response = adminPage.waitForResponse(
      (res) => res.request().method() === 'GET' && res.url().includes(`/units/${record.unitCode}/edit`),
    );

    await row.locator('span.icon-edit').click();

    expect((await response).status()).toBe(404);

    await expect(adminPage.locator('#app').getByText(UNIT_NOT_FOUND)).toBeVisible();
    await expect(adminPage.locator('input[name="symbol"]')).toBeHidden();
    await expect(adminPage.locator('#app .row').filter({ hasText: record.unitCode })).toHaveCount(0, { timeout: 15000 });
    expect(gridRequests).toBe(1);
  });

  test('saving an open unit modal after the unit was deleted closes it with an error', async ({ adminPage }) => {
    record = await createFamilyWithUnit(adminPage);

    const row = await openUnitRow(adminPage, record.id, record.unitCode);

    await row.locator('span.icon-edit').click();

    const symbol = adminPage.locator('input[name="symbol"]').first();
    await expect(symbol).toBeVisible({ timeout: 10000 });

    await deleteUnitElsewhere(adminPage, record.id, record.unitCode);

    await symbol.fill('qs2');

    const response = adminPage.waitForResponse(
      (res) => res.request().method() === 'POST' && res.url().includes(`/units/${record.unitCode}/update`),
    );

    await adminPage.getByRole('button', { name: 'Save', exact: true }).last().click();

    expect((await response).status()).toBe(404);

    await expect(adminPage.locator('#app').getByText(UNIT_NOT_FOUND)).toBeVisible();
    await expect(symbol).toBeHidden();
    await expect(adminPage.locator('#app .row').filter({ hasText: record.unitCode })).toHaveCount(0, { timeout: 15000 });
  });
});
